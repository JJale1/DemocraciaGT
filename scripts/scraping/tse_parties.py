#!/usr/bin/env python3
"""Scraper base del listado de partidos políticos del TSE (Guatemala).

Descarga (o lee de disco con ``--offline-file``) el listado público de partidos
políticos del Tribunal Supremo Electoral, extrae nombre, siglas, estado y URL
de la ficha oficial, deduplica por nombre normalizado, ordena alfabéticamente y
exporta un JSON y un CSV junto a un resumen por consola.

Sólo utiliza la biblioteca estándar (``urllib``, ``html.parser``, ``csv``,
``json``, ``argparse``, ``re``, ``pathlib``, ``logging``), por lo que se puede
ejecutar sin instalar dependencias.

Ejemplos de uso::

    # Red (URL primaria del TSE) y resumen por consola
    python3 scripts/scraping/tse_parties.py --verbose

    # Parsear un HTML guardado en disco (tests, sin red)
    python3 scripts/scraping/tse_parties.py --offline-file tests/fixture_tse.html

    # Comparar el listado del TSE con la tabla political_parties de la BD local
    python3 scripts/scraping/tse_parties.py --compare-db

    # Comparar contra un CSV exportado en lugar de consultar psql
    python3 scripts/scraping/tse_parties.py --compare-db --db-csv /tmp/political_parties.csv

Códigos de salida: 0 éxito, 2 error de red/HTTP/SSL, 3 sin partidos, 4 error de
escritura de archivos, 5 error al comparar con la base de datos.
"""

from __future__ import annotations

import argparse
import csv
import json
import logging
import re
import ssl
import subprocess
import sys
import unicodedata
from dataclasses import dataclass, field
from datetime import datetime, timezone
from html.parser import HTMLParser
from pathlib import Path
from typing import Iterable, Sequence
from urllib.error import HTTPError, URLError
from urllib.parse import urljoin, urlsplit
from urllib.request import Request, urlopen

LOGGER = logging.getLogger("tse_parties")

# --- Constantes de red -------------------------------------------------------

PORTAL_URL = "https://www.tse.org.gt/"
#: Listado oficial (categoría Joomla) con los partidos que participaron en el
#: proceso electoral 2023. ``limit=0`` devuelve todas las filas en una página.
PRIMARY_URL = (
    "https://www.tse.org.gt/publicaciones/op-resoluciones-2023/"
    "op-partidos-politicos?limit=0"
)
USER_AGENT = (
    "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) "
    "Chrome/122.0.0.0 Safari/537.36"
)
ACCEPT_LANGUAGE = "es-GT,es;q=0.9"
ACCEPT_HEADER = "text/html,application/xhtml+xml;q=0.9,*/*;q=0.8"
TIMEOUT_SECONDS = 20.0
MAX_DOWNLOAD_BYTES = 8 * 1024 * 1024
MAX_FALLBACK_URLS = 6

# --- Constantes de salida ----------------------------------------------------

DEFAULT_DB_NAME = "democracia_gt"
#: Estado asignado cuando el HTML no indica lo contrario: el listado del TSE
#: publica los partidos con personería jurídica registrada.
DEFAULT_STATUS = "vigente"
JSON_FILENAME = "tse_parties.json"
CSV_FILENAME = "tse_parties.csv"
CSV_HEADER = ("nombre", "siglas", "estado", "url_fuente")

EXIT_OK = 0
EXIT_NETWORK = 2
EXIT_NO_PARTIES = 3
EXIT_IO = 4
EXIT_DB = 5

# --- Patrones de reconocimiento ---------------------------------------------

_PARTY_KEYWORD_RE = re.compile(
    r"\b(?:PARTIDO|MOVIMIENTO|UNIDAD|FRENTE|COMUNIDAD|COALICI[OÓ]N|ALIANZA|"
    r"VAMOS|VOLUNTAD|PROSPERIDAD|BIENESTAR|VISI[OÓ]N|VICTORIA|CAMBIO|SEMILLA|"
    r"CABAL|VALOR|TODOS|PODEMOS|WINAQ|UNIONISTA|ELEFANTE|MI FAMILIA)\b",
    re.IGNORECASE,
)
#: Un enlace de ficha oficial termina en un slug tras la sección de partidos.
_PARTY_HREF_RE = re.compile(
    r"(?i)(?:op-partidos-politicos|organizaciones-politicas|partidos?-politicos?)"
    r"[^?#]*/[a-z0-9][a-z0-9._-]*"
)
_CANCELLED_RE = re.compile(r"\b(?:CANCELAD|CLAUSURAD|EXTINT|DISUELT|SUSPENDID|INHABILITAD)")
_IN_FORMATION_RE = re.compile(
    r"EN FORMACION|EN TRAMITE|EN PROCESO DE FORMACION|EN CONFORMACION"
)
_ACTIVE_RE = re.compile(r"\b(?:VIGENTE|ACTIVO|HABILITAD|INSCRIT[OA])")
_PARTY_LINE_RE = re.compile(
    r"^(?P<name>[^—–|]{3,90}?)\s*[—–|]\s*(?P<acronym>[A-Z0-9][A-Z0-9 .-]{0,14})$"
)

_GENERIC_LABELS = frozenset(
    {
        "PARTIDOS POLITICOS",
        "LISTADO PARTIDOS POLITICOS",
        "LISTADOS PARTIDOS POLITICOS",
        "ORGANIZACIONES POLITICAS",
        "LISTADO DE COMITES",
        "ESTADISTICAS DE AFILIADOS A PARTIDOS POLITICOS",
        "LEY ELECTORAL Y DE PARTIDOS POLITICOS",
        "INICIATIVAS DE REFORMAS A LA LEY ELECTORAL Y DE PARTIDOS POLITICOS",
        "COALICIONES",
        "INICIO",
        "VER MAS",
        "LEER MAS",
        "TSE",
        "SIDI",
    }
)

_COLUMN_ALIASES: dict[str, tuple[str, ...]] = {
    "name": ("NOMBRE", "PARTIDO", "ORGANIZACION", "DENOMINACION"),
    "acronym": ("SIGLAS", "SIGLA", "ACRONIMO", "ABREVIATURA"),
    "status": ("ESTADO", "SITUACION", "CONDICION"),
}

_SLUG_STOPWORDS = frozenset(
    {"de", "del", "la", "las", "el", "los", "y", "para", "por", "con", "en"}
)

#: Correcciones puntuales de siglas donde el slug del TSE no es representativo.
_ACRONYM_OVERRIDES: dict[str, str] = {
    "MI FAMILIA": "MI FAMILIA",
    "PARTIDO DE OPORTUNIDADES Y DESARROLLO": "POD",
}


# --- Modelo de dominio -------------------------------------------------------


@dataclass(frozen=True, slots=True)
class Party:
    """Partido político tal como lo publica el TSE."""

    name: str
    acronym: str = ""
    status: str = DEFAULT_STATUS
    source_url: str = ""

    def to_dict(self) -> dict[str, str]:
        """Devuelve el partido como diccionario serializable a JSON."""
        return {
            "name": self.name,
            "acronym": self.acronym,
            "status": self.status,
            "source_url": self.source_url,
        }


@dataclass(frozen=True, slots=True)
class DiffReport:
    """Resultado de comparar el listado del TSE con la tabla ``political_parties``."""

    tse_count: int
    db_count: int
    missing_in_db: tuple[Party, ...]
    extra_in_db: tuple[tuple[str, str], ...]


@dataclass(frozen=True, slots=True)
class _Link:
    """Enlace crudo detectado por el parser."""

    href: str
    text: str


@dataclass(frozen=True, slots=True)
class _Cell:
    """Celda de tabla con su texto y los enlaces que contiene."""

    text: str
    links: tuple[_Link, ...] = ()


class ScrapeError(RuntimeError):
    """Error controlado (red, HTTP/SSL, entrada o salida) con contexto útil."""

    def __init__(
        self,
        message: str,
        *,
        status_code: int | None = None,
        url: str | None = None,
        exit_code: int = EXIT_NETWORK,
    ) -> None:
        super().__init__(message)
        self.status_code = status_code
        self.url = url
        self.exit_code = exit_code


# --- Normalización de texto --------------------------------------------------


def strip_accents(value: str) -> str:
    """Elimina los diacríticos de ``value`` conservando el resto de caracteres."""
    decomposed = unicodedata.normalize("NFD", value or "")
    return "".join(ch for ch in decomposed if unicodedata.category(ch) != "Mn")


def normalize_text(value: str) -> str:
    """Devuelve el texto en mayúsculas, sin acentos y con espacios colapsados."""
    cleaned = (value or "").replace("\xa0", " ")
    return re.sub(r"\s+", " ", strip_accents(cleaned)).strip().upper()


def normalize_key(value: str) -> str:
    """Clave de deduplicación y orden: sin acentos, sin signos y en mayúsculas."""
    text = re.sub(r"[^A-Z0-9 ]+", " ", normalize_text(value))
    return re.sub(r"\s+", " ", text).strip()


def _clean_text(value: str) -> str:
    """Colapsa espacios (incluido ``\\xa0``) y recorta los extremos."""
    return re.sub(r"\s+", " ", (value or "").replace("\xa0", " ")).strip()


def normalize_acronym(value: str) -> str:
    """Normaliza unas siglas: sin paréntesis, sin punto final y en mayúsculas."""
    text = _clean_text(value).strip("()[]{}.,;:")
    return re.sub(r"\s+", " ", text).upper()


# --- Descarga HTTP -----------------------------------------------------------


def fetch_html(url: str, *, timeout: float = TIMEOUT_SECONDS) -> tuple[str, str]:
    """Descarga ``url`` y devuelve ``(html, url_final)``.

    Traduce cualquier fallo de red, HTTP o SSL a :class:`ScrapeError` con un
    mensaje en español, de modo que el programa nunca escape con un traceback.

    Args:
        url: Dirección HTTP(S) a descargar.
        timeout: Segundos de espera para la conexión y la lectura.

    Raises:
        ScrapeError: si la descarga falla o la respuesta excede el tamaño máximo.
    """
    request = Request(
        url,
        headers={
            "User-Agent": USER_AGENT,
            "Accept-Language": ACCEPT_LANGUAGE,
            "Accept": ACCEPT_HEADER,
        },
        method="GET",
    )
    try:
        with urlopen(
            request, timeout=timeout, context=ssl.create_default_context()
        ) as response:
            charset = response.headers.get_content_charset() or "utf-8"
            raw = response.read(MAX_DOWNLOAD_BYTES + 1)
            final_url = response.geturl()
    except HTTPError as exc:
        raise ScrapeError(
            f"HTTP {exc.code} {exc.reason} al solicitar {url}",
            status_code=exc.code,
            url=url,
        ) from exc
    except URLError as exc:
        reason = getattr(exc, "reason", exc)
        if isinstance(reason, ssl.SSLError):
            raise ScrapeError(
                f"Error SSL/TLS al solicitar {url}: {reason}", url=url
            ) from exc
        raise ScrapeError(
            f"No se pudo conectar con {url}: {reason}", url=url
        ) from exc
    except ssl.SSLError as exc:
        raise ScrapeError(
            f"Error SSL/TLS al solicitar {url}: {exc.reason or exc}", url=url
        ) from exc
    except TimeoutError as exc:
        raise ScrapeError(
            f"Tiempo de espera agotado ({timeout:g} s) al solicitar {url}", url=url
        ) from exc
    except OSError as exc:
        raise ScrapeError(
            f"Fallo de entrada/salida al solicitar {url}: {exc.strerror or exc}",
            url=url,
        ) from exc

    if len(raw) > MAX_DOWNLOAD_BYTES:
        raise ScrapeError(
            f"La respuesta de {url} supera el límite de "
            f"{MAX_DOWNLOAD_BYTES // (1024 * 1024)} MB",
            url=url,
        )
    LOGGER.debug("Descarga OK: %s -> %s (%d bytes, %s)", url, final_url, len(raw), charset)
    return raw.decode(charset, errors="replace").lstrip("\ufeff"), final_url


def read_offline_html(path: Path) -> str:
    """Lee un HTML guardado en disco probando UTF-8 y, en su defecto, latin-1.

    Raises:
        ScrapeError: si el archivo no existe o no se puede leer.
    """
    try:
        raw = path.read_bytes()
    except FileNotFoundError as exc:
        raise ScrapeError(
            f"No existe el archivo offline {path}", exit_code=EXIT_IO
        ) from exc
    except OSError as exc:
        raise ScrapeError(
            f"No se pudo leer {path}: {exc.strerror or exc}", exit_code=EXIT_IO
        ) from exc
    for encoding in ("utf-8-sig", "utf-8", "latin-1"):
        try:
            return raw.decode(encoding)
        except UnicodeDecodeError:
            continue
    return raw.decode("utf-8", errors="replace")


def discover_party_urls(html_text: str, base_url: str) -> list[str]:
    """Devuelve URLs candidatas del mismo dominio cuyos enlaces mencionan "partido".

    Se usa como red de seguridad cuando la URL primaria no trae partidos: se
    inspecciona el HTML recibido y se ordenan primero las páginas de "listado".
    """
    parser = _TseHTMLParser()
    parser.feed(html_text)
    parser.close()
    host = urlsplit(base_url).netloc
    seen: set[str] = set()
    candidates: list[tuple[int, str]] = []
    for link in parser.links:
        href = (link.href or "").strip()
        if not href or href.startswith(("mailto:", "javascript:", "#")):
            continue
        absolute = urljoin(base_url, href)
        parts = urlsplit(absolute)
        if parts.netloc != host or "partido" not in absolute.lower():
            continue
        if parts.path.rstrip("/") in ("", "/"):
            continue
        score = 0
        if "listado" in absolute.lower():
            score += 2
        if "organizaciones-politicas" in absolute.lower():
            score += 1
        if absolute not in seen:
            seen.add(absolute)
            candidates.append((score, absolute))
    candidates.sort(key=lambda item: item[0], reverse=True)
    return [url for _, url in candidates[:MAX_FALLBACK_URLS]]


# --- Parser HTML -------------------------------------------------------------


class _TseHTMLParser(HTMLParser):
    """Recolector tolerante de tablas, enlaces y líneas de texto visibles.

    Tolera HTML mal formado (Joomla/SP Page Builder) porque mantiene pilas
    propias de tabla/fila/celda y cierra las estructuras abiertas al finalizar.
    """

    _SKIP_TAGS = frozenset({"script", "style", "noscript", "template"})
    _BREAK_TAGS = frozenset(
        {"br", "p", "div", "li", "tr", "td", "th", "h1", "h2", "h3", "section"}
    )

    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self._tables: list[list[list[_Cell]]] = []
        self._table_stack: list[list[list[_Cell]]] = []
        self._row: list[_Cell] | None = None
        self._cell_buffer: list[str] | None = None
        self._cell_links: list[_Link] = []
        self._links: list[_Link] = []
        self._lines: list[str] = []
        self._line_buffer: list[str] = []
        self._link_href: str | None = None
        self._link_buffer: list[str] = []
        self._link_depth = 0
        self._skip_depth = 0

    # -- API de lectura --------------------------------------------------

    @property
    def tables(self) -> tuple[tuple[tuple[_Cell, ...], ...], ...]:
        """Tablas encontradas, como tuplas inmutables de filas y celdas."""
        return tuple(
            tuple(tuple(row) for row in table if row) for table in self._tables if table
        )

    @property
    def links(self) -> tuple[_Link, ...]:
        """Todos los enlaces encontrados, en orden de aparición."""
        return tuple(self._links)

    @property
    def lines(self) -> tuple[str, ...]:
        """Líneas de texto visibles, usadas por el fallback de texto plano."""
        return tuple(self._lines)

    # -- Hooks de HTMLParser ---------------------------------------------

    def handle_starttag(
        self, tag: str, attrs: list[tuple[str, str | None]]
    ) -> None:
        """Procesa una etiqueta de apertura."""
        self._start(tag.lower(), attrs)

    def handle_startendtag(
        self, tag: str, attrs: list[tuple[str, str | None]]
    ) -> None:
        """Procesa etiquetas autocerradas (``<br/>``, ``<img/>``)."""
        self._start(tag.lower(), attrs)
        self.handle_endtag(tag.lower())

    def handle_endtag(self, tag: str) -> None:
        """Procesa una etiqueta de cierre, cerrando estructuras abiertas."""
        name = tag.lower()
        if name in self._SKIP_TAGS:
            self._skip_depth = max(0, self._skip_depth - 1)
            return
        if name == "a":
            self._close_link()
        elif name in ("td", "th"):
            self._flush_cell()
        elif name == "tr":
            self._flush_cell()
            self._flush_row()
        elif name == "table":
            self._flush_cell()
            self._flush_row()
            if self._table_stack:
                self._table_stack.pop()
        if name in self._BREAK_TAGS:
            self._flush_line()

    def handle_data(self, data: str) -> None:
        """Acumula texto en la celda, el enlace y/o la línea en curso."""
        if self._skip_depth:
            return
        if self._cell_buffer is not None:
            self._cell_buffer.append(data)
        else:
            self._append_line_data(data)
        if self._link_href is not None:
            self._link_buffer.append(data)

    # -- Internos --------------------------------------------------------

    def _append_line_data(self, data: str) -> None:
        """Agrega texto al buffer de línea respetando los saltos de línea del HTML."""
        for index, fragment in enumerate(data.split("\n")):
            if index:
                self._flush_line()
            if fragment:
                self._line_buffer.append(fragment)

    def _start(self, name: str, attrs: list[tuple[str, str | None]]) -> None:
        """Abre la estructura correspondiente a la etiqueta ``name``."""
        if name in self._SKIP_TAGS:
            self._skip_depth += 1
            return
        if self._skip_depth:
            return
        if name == "a":
            href = dict(attrs).get("href")
            if self._link_href is not None:
                self._link_depth += 1
            elif href:
                self._link_href = href
                self._link_buffer = []
                self._link_depth = 0
        elif name == "table":
            new_table: list[list[_Cell]] = []
            self._table_stack.append(new_table)
            self._tables.append(new_table)
            self._flush_cell()
            self._flush_row()
        elif name == "tr":
            self._flush_cell()
            self._flush_row()
            self._row = []
        elif name in ("td", "th"):
            self._flush_cell()
            self._cell_buffer = []
            self._cell_links = []
        if name in self._BREAK_TAGS:
            self._flush_line()

    def _close_link(self) -> None:
        """Registra el enlace en curso (con su texto) y lo cierra."""
        if self._link_href is None:
            return
        if self._link_depth:
            self._link_depth -= 1
            return
        link = _Link(href=self._link_href.strip(), text=_clean_text("".join(self._link_buffer)))
        self._links.append(link)
        if self._cell_buffer is not None:
            self._cell_links.append(link)
        self._link_href = None
        self._link_buffer = []

    def _flush_cell(self) -> None:
        """Cierra la celda en curso y la agrega a la fila actual."""
        if self._cell_buffer is None:
            return
        cell = _Cell(
            text=_clean_text("".join(self._cell_buffer)),
            links=tuple(self._cell_links),
        )
        if self._row is not None:
            self._row.append(cell)
        self._cell_buffer = None
        self._cell_links = []

    def _flush_row(self) -> None:
        """Cierra la fila en curso y la agrega a la tabla abierta."""
        if self._row is None:
            return
        if self._table_stack:
            self._table_stack[-1].append(self._row)
        self._row = None

    def _flush_line(self) -> None:
        """Cierra la línea de texto en curso si tiene contenido."""
        text = _clean_text("".join(self._line_buffer))
        self._line_buffer = []
        if text:
            self._lines.append(text)


# --- Helpers de reconocimiento ----------------------------------------------


def _looks_like_party_name(value: str) -> bool:
    """Indica si ``value`` parece el nombre de un partido y no una etiqueta de menú."""
    cleaned = _clean_text(value)
    key = normalize_key(cleaned)
    if not key or key in _GENERIC_LABELS:
        return False
    if not 3 <= len(key) <= 90 or len(key.split()) > 9:
        return False
    if not any(ch.isalpha() for ch in key):
        return False
    letters = [ch for ch in cleaned if ch.isalpha()]
    upper_ratio = sum(1 for ch in letters if ch.isupper()) / max(len(letters), 1)
    return bool(_PARTY_KEYWORD_RE.search(cleaned)) or upper_ratio >= 0.7


def _is_party_href(href: str) -> bool:
    """Indica si el enlace apunta a una ficha de partido (y no a una sección)."""
    return bool(href) and bool(_PARTY_HREF_RE.search(href))


def _acronym_from_href(href: str) -> str:
    """Deriva unas siglas a partir del slug de la ficha oficial del TSE."""
    path = urlsplit(href).path.rstrip("/")
    slug = path.rsplit("/", 1)[-1]
    if slug.lower().startswith("pp-"):
        slug = slug[3:]
    tokens = [token for token in re.split(r"[^A-Za-z0-9]+", slug) if token]
    if not tokens:
        return ""
    if len(tokens) == 1:
        token = tokens[0].upper()
        return token if 2 <= len(token) <= 16 else ""
    if len(tokens) <= 3:
        joined = "-".join(token.upper() for token in tokens)
        if 3 <= len(joined) <= 18:
            return joined
    initials = "".join(
        token[0].upper() for token in tokens if token.lower() not in _SLUG_STOPWORDS
    )
    return initials if 2 <= len(initials) <= 6 else ""


def _acronym_from_name(name: str) -> str:
    """Usa el propio nombre como siglas cuando ya es un acrónimo corto en mayúsculas."""
    cleaned = _clean_text(name)
    if len(cleaned) <= 12 and " " not in cleaned and cleaned.isupper():
        return cleaned
    return ""


def _acronym_for(name: str, href: str) -> str:
    """Calcula las siglas de un partido: override, slug y, por último, el nombre."""
    override = _ACRONYM_OVERRIDES.get(normalize_key(name))
    if override:
        return normalize_acronym(override)
    return normalize_acronym(_acronym_from_href(href) or _acronym_from_name(name))


def _infer_status(text: str) -> str:
    """Deduce el estado del partido a partir del texto; vacío si no hay pistas."""
    normalized = normalize_text(text)
    if not normalized:
        return ""
    if _CANCELLED_RE.search(normalized):
        return "cancelado"
    if _IN_FORMATION_RE.search(normalized):
        return "en formación"
    if _ACTIVE_RE.search(normalized):
        return "vigente"
    return ""


def _map_columns(cells: Sequence[str]) -> dict[str, int]:
    """Mapea nombres de columna genéricos a índices (nombre, siglas, estado)."""
    mapping: dict[str, int] = {}
    for index, raw in enumerate(cells):
        key = normalize_key(raw)
        if not key:
            continue
        for field_name, aliases in _COLUMN_ALIASES.items():
            if field_name not in mapping and any(alias in key for alias in aliases):
                mapping[field_name] = index
    return mapping


def _cell_at(row: Sequence[_Cell], index: int | None) -> str:
    """Devuelve el texto de la celda ``index`` de ``row``, o cadena vacía."""
    if index is None or index < 0 or index >= len(row):
        return ""
    return row[index].text


# --- Extracción de partidos --------------------------------------------------


def _parties_from_row(
    row: Sequence[_Cell], columns: dict[str, int], base_url: str
) -> list[Party]:
    """Extrae los partidos de una fila de tabla (0 o 1 resultados)."""
    if not row:
        return []
    texts = [cell.text for cell in row if cell.text]
    row_links = [link for cell in row for link in cell.links if _is_party_href(link.href)]
    context = " ".join(texts)

    name = _cell_at(row, columns.get("name"))
    acronym = _cell_at(row, columns.get("acronym"))
    status = _infer_status(_cell_at(row, columns.get("status"))) or _infer_status(context)

    if not name and row_links:
        name = row_links[0].text
    if not name and len(texts) == 1:
        name = texts[0]
    if not _looks_like_party_name(name):
        return []

    href = row_links[0].href if row_links else ""
    return [
        Party(
            name=_clean_text(name),
            acronym=_acronym_for(name, href) if not acronym else normalize_acronym(acronym),
            status=status or DEFAULT_STATUS,
            source_url=urljoin(base_url, href) if href else "",
        )
    ]


def _parties_from_tables(
    tables: Iterable[tuple[tuple[_Cell, ...], ...]], base_url: str
) -> list[Party]:
    """Extrae partidos de todas las tablas, detectando cabeceras de columnas."""
    parties: list[Party] = []
    for table in tables:
        if not table:
            continue
        columns = _map_columns([cell.text for cell in table[0]])
        rows = table[1:] if columns else table
        for row in rows:
            parties.extend(_parties_from_row(row, columns, base_url))
    return parties


def _parties_from_links(links: Iterable[_Link], base_url: str) -> list[Party]:
    """Extrae partidos de enlaces sueltos (tarjetas, listas y menús de fichas)."""
    parties: list[Party] = []
    for link in links:
        if not _is_party_href(link.href) or not _looks_like_party_name(link.text):
            continue
        name = _clean_text(link.text)
        parties.append(
            Party(
                name=name,
                acronym=_acronym_for(name, link.href),
                status=DEFAULT_STATUS,
                source_url=urljoin(base_url, link.href),
            )
        )
    return parties


def _parties_from_text(lines: Iterable[str], base_url: str) -> list[Party]:
    """Fallback para HTML sin tablas ni enlaces: detecta líneas "PARTIDO X — SIGLAS"."""
    parties: list[Party] = []
    for line in lines:
        cleaned = _clean_text(line)
        if not _PARTY_KEYWORD_RE.search(cleaned):
            continue
        match = _PARTY_LINE_RE.match(cleaned)
        if match:
            name = match.group("name")
            acronym = normalize_acronym(match.group("acronym"))
        else:
            name, acronym = cleaned, ""
        if not _looks_like_party_name(name):
            continue
        parties.append(
            Party(
                name=_clean_text(name),
                acronym=acronym or _acronym_for(name, ""),
                status=_infer_status(cleaned) or DEFAULT_STATUS,
                source_url=base_url,
            )
        )
    return parties


def _merge_parties(parties: Iterable[Party]) -> tuple[Party, ...]:
    """Deduplica por nombre normalizado completando campos y ordena A-Z.

    El primer registro de cada nombre manda; los posteriores sólo rellenan los
    campos que estén vacíos (siglas, estado o URL), sin mutar objetos.
    """
    merged: dict[str, Party] = {}
    for party in parties:
        key = normalize_key(party.name)
        if not key:
            continue
        current = merged.get(key)
        if current is None:
            merged[key] = party
            continue
        merged[key] = Party(
            name=current.name,
            acronym=current.acronym or party.acronym,
            status=current.status or party.status,
            source_url=current.source_url or party.source_url,
        )
    return tuple(sorted(merged.values(), key=lambda item: (normalize_key(item.name), item.name)))


def parse_parties(html_text: str, base_url: str) -> tuple[Party, ...]:
    """Extrae los partidos de un documento HTML.

    Estrategia en cascada: tablas → enlaces/tarjetas → texto plano. Devuelve la
    tupla ordenada y deduplicada (vacía si el HTML no contiene partidos).
    """
    parser = _TseHTMLParser()
    parser.feed(html_text)
    parser.close()

    found = _parties_from_tables(parser.tables, base_url)
    found.extend(_parties_from_links(parser.links, base_url))
    merged = _merge_parties(found)
    if merged:
        return merged
    LOGGER.info("Sin tablas ni enlaces útiles; se intenta el fallback de texto plano")
    return _merge_parties(_parties_from_text(parser.lines, base_url))


# --- Obtención del HTML ------------------------------------------------------


def collect_html(preferred_url: str | None) -> tuple[str, str]:
    """Obtiene el HTML del listado y devuelve ``(html, url_fuente)``.

    Intenta primero ``preferred_url`` (o la URL primaria del TSE) y, si esa
    página responde pero no contiene partidos, prueba enlaces candidatos del
    mismo dominio descubiertos en el HTML (los que mencionan "partido").

    Raises:
        ScrapeError: si ninguna fuente devuelve partidos.
    """
    pending: list[str] = [preferred_url or PRIMARY_URL]
    tried: set[str] = set()
    evidence: list[str] = []
    while pending and len(tried) < MAX_FALLBACK_URLS + 1:
        url = pending.pop(0)
        if url in tried:
            continue
        tried.add(url)
        try:
            html_text, final_url = fetch_html(url)
        except ScrapeError as exc:
            evidence.append(str(exc))
            LOGGER.warning("%s", exc)
            continue
        if parse_parties(html_text, final_url):
            return html_text, final_url
        evidence.append(
            f"{final_url}: HTTP OK pero sin partidos detectados "
            f"({len(html_text)} bytes)"
        )
        LOGGER.info("Sin partidos en %s; se buscan rutas alternativas", final_url)
        if preferred_url:
            continue
        pending.extend(
            candidate
            for candidate in discover_party_urls(html_text, final_url)
            if candidate not in tried
        )
    raise ScrapeError(
        "No fue posible obtener el listado de partidos del TSE. Evidencia: "
        + " | ".join(evidence or ["sin intentos registrados"])
    )


def _html_evidence(html_text: str, limit: int = 300) -> str:
    """Devuelve los primeros caracteres del HTML como evidencia de diagnóstico."""
    collapsed = re.sub(r"\s+", " ", html_text or "").strip()
    return collapsed[:limit] or "(vacío)"


# --- Persistencia ------------------------------------------------------------


def ensure_out_dir(out_dir: Path) -> None:
    """Crea la carpeta de salida (y sus padres) si no existe.

    Raises:
        ScrapeError: si no se puede crear.
    """
    try:
        out_dir.mkdir(parents=True, exist_ok=True)
    except OSError as exc:
        raise ScrapeError(
            f"No se pudo crear la carpeta de salida {out_dir}: {exc.strerror or exc}",
            exit_code=EXIT_IO,
        ) from exc


def ensure_gitignore(scraper_dir: Path, out_dir: Path) -> Path:
    """Garantiza un ``.gitignore`` que excluya la carpeta de salida."""
    gitignore = scraper_dir / ".gitignore"
    try:
        entry = out_dir.resolve().relative_to(scraper_dir.resolve()).as_posix().rstrip("/")
    except ValueError:
        entry = out_dir.name
    entry = f"{entry}/"
    try:
        existing = gitignore.read_text(encoding="utf-8") if gitignore.exists() else ""
        lines = {line.strip() for line in existing.splitlines()}
        if entry not in lines:
            prefix = "" if not existing or existing.endswith("\n") else "\n"
            gitignore.write_text(f"{existing}{prefix}{entry}\n", encoding="utf-8")
    except OSError as exc:
        raise ScrapeError(
            f"No se pudo actualizar {gitignore}: {exc.strerror or exc}",
            exit_code=EXIT_IO,
        ) from exc
    return gitignore


def write_json(path: Path, payload: dict[str, object]) -> None:
    """Escribe ``payload`` como JSON UTF-8 de forma atómica.

    Raises:
        ScrapeError: si la escritura falla.
    """
    temporary = path.with_name(f"{path.name}.tmp")
    try:
        temporary.write_text(
            json.dumps(payload, ensure_ascii=False, indent=2) + "\n", encoding="utf-8"
        )
        temporary.replace(path)
    except OSError as exc:
        raise ScrapeError(
            f"No se pudo escribir {path}: {exc.strerror or exc}", exit_code=EXIT_IO
        ) from exc


def write_csv(path: Path, parties: Sequence[Party]) -> None:
    """Escribe el CSV con cabecera ``nombre,siglas,estado,url_fuente``.

    Raises:
        ScrapeError: si la escritura falla.
    """
    temporary = path.with_name(f"{path.name}.tmp")
    try:
        with temporary.open("w", encoding="utf-8", newline="") as handle:
            writer = csv.writer(handle, lineterminator="\n")
            writer.writerow(CSV_HEADER)
            for party in parties:
                writer.writerow(
                    [party.name, party.acronym, party.status, party.source_url]
                )
        temporary.replace(path)
    except OSError as exc:
        raise ScrapeError(
            f"No se pudo escribir {path}: {exc.strerror or exc}", exit_code=EXIT_IO
        ) from exc


# --- Comparación con la base de datos ---------------------------------------


def read_db_csv(path: Path) -> list[tuple[str, str]]:
    """Lee un CSV exportado de ``political_parties`` y devuelve ``(siglas, nombre)``.

    Acepta cabeceras con acentos y mayúsculas (``acronym``/``siglas``,
    ``name``/``nombre``) y también la salida de ``psql -tAc`` sin cabecera
    (``ACRÓNIMO|Nombre``).

    Raises:
        ScrapeError: si el archivo no se puede leer o no tiene columnas válidas.
    """
    try:
        with path.open(encoding="utf-8-sig", newline="") as handle:
            rows = [tuple(row) for row in csv.reader(handle)]
    except FileNotFoundError as exc:
        raise ScrapeError(f"No existe el CSV de la BD {path}", exit_code=EXIT_DB) from exc
    except OSError as exc:
        raise ScrapeError(
            f"No se pudo leer el CSV de la BD {path}: {exc.strerror or exc}",
            exit_code=EXIT_DB,
        ) from exc

    rows = [row for row in rows if any(cell.strip() for cell in row)]
    if not rows:
        return []
    header = [normalize_key(cell) for cell in rows[0]]
    acronym_index = next(
        (
            index
            for index, value in enumerate(header)
            if value in {"ACRONYM", "SIGLAS", "SIGLA", "ACRONIMO"}
        ),
        None,
    )
    name_index = next(
        (
            index
            for index, value in enumerate(header)
            if value in {"NAME", "NOMBRE", "PARTIDO", "NOMBRE DEL PARTIDO"}
        ),
        None,
    )
    if acronym_index is None or name_index is None:
        raise ScrapeError(
            f"El CSV {path} debe tener columnas 'acronym'/'siglas' y 'name'/'nombre'; "
            f"cabecera encontrada: {rows[0]}",
            exit_code=EXIT_DB,
        )
    result: list[tuple[str, str]] = []
    for row in rows[1:]:
        if len(row) <= max(acronym_index, name_index):
            continue
        result.append((row[acronym_index].strip(), row[name_index].strip()))
    return result


def query_db_via_psql(repo_root: Path, db_name: str) -> list[tuple[str, str]]:
    """Consulta ``political_parties`` con el wrapper ``scripts/psql`` del repo.

    Raises:
        ScrapeError: si psql no está disponible o la consulta falla.
    """
    psql = repo_root / "scripts" / "psql"
    if not psql.is_file():
        raise ScrapeError(
            f"No se encontró el cliente {psql}; use --db-csv para comparar con un "
            "CSV exportado (./scripts/psql -d democracia_gt -tAc "
            '"select acronym, name from political_parties order by acronym" > bd.csv)',
            exit_code=EXIT_DB,
        )
    sql = "select acronym, name from political_parties order by acronym"
    try:
        completed = subprocess.run(
            [str(psql), "-d", db_name, "-tAc", sql],
            capture_output=True,
            text=True,
            timeout=120,
            check=False,
        )
    except FileNotFoundError as exc:
        raise ScrapeError(
            f"No se pudo ejecutar {psql}: {exc.strerror or exc}", exit_code=EXIT_DB
        ) from exc
    except subprocess.SubprocessError as exc:
        raise ScrapeError(
            f"Fallo al ejecutar psql: {exc}", exit_code=EXIT_DB
        ) from exc
    if completed.returncode != 0:
        detail = (completed.stderr or "").strip().splitlines()
        raise ScrapeError(
            f"psql terminó con código {completed.returncode}: "
            f"{detail[-1] if detail else 'sin detalle'}",
            exit_code=EXIT_DB,
        )
    rows: list[tuple[str, str]] = []
    for line in completed.stdout.splitlines():
        if "|" not in line:
            continue
        acronym, _, name = line.partition("|")
        if name.strip():
            rows.append((acronym.strip(), name.strip()))
    return rows


def _acronym_tokens(acronym: str) -> set[str]:
    """Descompone unas siglas en claves comparables (``URNG-MAIZ`` → URNG, MAIZ)."""
    tokens = {
        normalize_key(token)
        for token in re.split(r"[^A-Za-z0-9]+", acronym or "")
    }
    tokens.discard("")
    if acronym:
        tokens.add(normalize_key(acronym))
    return tokens


def compare_with_db(
    parties: Sequence[Party], db_rows: Sequence[tuple[str, str]]
) -> DiffReport:
    """Calcula qué partidos faltan en la BD y cuáles sobran respecto al TSE."""
    db_acronyms: set[str] = set()
    db_names: dict[str, tuple[str, str]] = {}
    for acronym, name in db_rows:
        db_acronyms.update(_acronym_tokens(acronym))
        db_names[normalize_key(name)] = (acronym, name)

    tse_acronyms: set[str] = set()
    tse_names: set[str] = set()
    missing: list[Party] = []
    for party in parties:
        tokens = _acronym_tokens(party.acronym)
        name_key = normalize_key(party.name)
        tse_acronyms.update(tokens)
        tse_names.add(name_key)
        if tokens & db_acronyms or name_key in db_names:
            continue
        missing.append(party)

    extra = tuple(
        (acronym, name)
        for key, (acronym, name) in db_names.items()
        if key not in tse_names and not (_acronym_tokens(acronym) & tse_acronyms)
    )
    return DiffReport(
        tse_count=len(parties),
        db_count=len(db_rows),
        missing_in_db=tuple(missing),
        extra_in_db=extra,
    )


def print_diff(report: DiffReport, source_label: str) -> None:
    """Imprime el diff legible entre el listado del TSE y la base de datos."""
    print("")
    print(f"Comparación con {source_label}")
    print(f"  TSE: {report.tse_count} partidos | BD: {report.db_count} partidos")
    print(f"  Faltan en la BD ({len(report.missing_in_db)}):")
    if report.missing_in_db:
        for party in report.missing_in_db:
            acronym = party.acronym or "—"
            print(f"    + {acronym:<14} {party.name}")
    else:
        print("    (ninguno)")
    print(f"  Sobran en la BD ({len(report.extra_in_db)}):")
    if report.extra_in_db:
        for acronym, name in report.extra_in_db:
            print(f"    - {acronym or '—':<14} {name}")
    else:
        print("    (ninguno)")


# --- Resumen por consola -----------------------------------------------------


def print_summary(
    parties: Sequence[Party], source: str, json_path: Path, csv_path: Path
) -> None:
    """Imprime el resumen por consola del scraping (stdout, no logging)."""
    print(f"Fuente: {source}")
    print(f"Partidos extraídos: {len(parties)}")
    print("")
    print(f"{'SIGLAS':<16}{'ESTADO':<14}NOMBRE")
    print("-" * 78)
    for party in parties:
        acronym = (party.acronym or "—")[:15]
        status = (party.status or "—")[:13]
        print(f"{acronym:<16}{status:<14}{party.name}")
    print("-" * 78)
    print(f"JSON: {json_path}")
    print(f"CSV:  {csv_path}")


# --- Flujo principal ---------------------------------------------------------


def _resolve_source(args: argparse.Namespace) -> tuple[str, str]:
    """Devuelve ``(html, url_fuente)`` según las opciones de ejecución."""
    if args.offline_file:
        path = Path(args.offline_file).expanduser()
        return read_offline_html(path), f"offline:{path}"
    return collect_html(args.url)


def _build_payload(parties: Sequence[Party], source: str) -> dict[str, object]:
    """Construye el objeto JSON de salida."""
    return {
        "source": source,
        "fetched_at": datetime.now(timezone.utc).isoformat(timespec="seconds"),
        "count": len(parties),
        "parties": [party.to_dict() for party in parties],
    }


def _compare(args: argparse.Namespace, parties: Sequence[Party], repo_root: Path) -> int:
    """Ejecuta la comparación con la BD e imprime el diff; devuelve el código de salida."""
    try:
        if args.db_csv:
            db_rows = read_db_csv(Path(args.db_csv).expanduser())
            label = f"el CSV {args.db_csv}"
        else:
            db_rows = query_db_via_psql(repo_root, args.db_name)
            label = f"la base de datos '{args.db_name}'"
    except ScrapeError as exc:
        LOGGER.error("%s", exc)
        return exc.exit_code
    LOGGER.debug("Filas leídas de la BD: %d", len(db_rows))
    print_diff(compare_with_db(parties, db_rows), label)
    return EXIT_OK


def run(args: argparse.Namespace) -> int:
    """Ejecuta el scraping completo y devuelve el código de salida."""
    html_text, source = _resolve_source(args)
    base_url = args.url or PRIMARY_URL
    parties = parse_parties(html_text, base_url)
    if not parties:
        LOGGER.error(
            "No se encontraron partidos en %s. Evidencia: HTML de %d bytes, "
            "primeros caracteres: %s",
            source,
            len(html_text),
            _html_evidence(html_text),
        )
        return EXIT_NO_PARTIES

    out_dir = Path(args.out_dir).expanduser()
    ensure_out_dir(out_dir)
    scraper_dir = Path(__file__).resolve().parent
    ensure_gitignore(scraper_dir, out_dir)

    json_path = out_dir / JSON_FILENAME
    csv_path = out_dir / CSV_FILENAME
    write_json(json_path, _build_payload(parties, source))
    write_csv(csv_path, parties)
    print_summary(parties, source, json_path, csv_path)

    if args.compare_db:
        repo_root = scraper_dir.parents[1]
        return _compare(args, parties, repo_root)
    return EXIT_OK


def configure_logging(verbose: bool) -> None:
    """Configura ``logging`` hacia stderr con formato compacto."""
    logging.basicConfig(
        level=logging.DEBUG if verbose else logging.INFO,
        format="%(levelname)s %(name)s: %(message)s",
        stream=sys.stderr,
        force=True,
    )


def build_arg_parser() -> argparse.ArgumentParser:
    """Construye el parser de argumentos de la línea de comandos."""
    default_out = Path(__file__).resolve().parent / "out"
    parser = argparse.ArgumentParser(
        prog="tse_parties.py",
        description=(
            "Extrae el listado de partidos políticos del TSE de Guatemala y lo "
            "exporta a JSON y CSV."
        ),
        epilog=(
            "Ejemplos:\n"
            "  python3 scripts/scraping/tse_parties.py --verbose\n"
            "  python3 scripts/scraping/tse_parties.py "
            "--offline-file tests/fixture_tse.html\n"
            "  python3 scripts/scraping/tse_parties.py --compare-db\n"
            "  python3 scripts/scraping/tse_parties.py --compare-db "
            "--db-csv bd.csv\n"
        ),
        formatter_class=argparse.RawDescriptionHelpFormatter,
    )
    parser.add_argument(
        "--url",
        help=f"URL del listado del TSE (por defecto: {PRIMARY_URL})",
    )
    parser.add_argument(
        "--out-dir",
        default=str(default_out),
        help=f"Carpeta de salida para JSON/CSV (por defecto: {default_out})",
    )
    parser.add_argument(
        "--verbose",
        "-v",
        action="store_true",
        help="Muestra trazas detalladas por stderr",
    )
    parser.add_argument(
        "--offline-file",
        metavar="RUTA",
        help="Parsea un HTML guardado en disco en lugar de consultar la red",
    )
    parser.add_argument(
        "--compare-db",
        action="store_true",
        help="Compara el listado con la tabla political_parties y muestra el diff",
    )
    parser.add_argument(
        "--db-csv",
        metavar="RUTA",
        help=(
            "CSV exportado de political_parties (acronym,name) a usar en la "
            "comparación; implica --compare-db"
        ),
    )
    parser.add_argument(
        "--db-name",
        default=DEFAULT_DB_NAME,
        help=f"Base de datos a consultar con scripts/psql (por defecto: {DEFAULT_DB_NAME})",
    )
    return parser


def main(argv: Sequence[str] | None = None) -> int:
    """Punto de entrada: parsea argumentos, ejecuta y traduce errores a códigos."""
    args = build_arg_parser().parse_args(argv)
    configure_logging(args.verbose)
    if args.db_csv and not args.compare_db:
        args.compare_db = True
        LOGGER.info("--db-csv implica --compare-db")
    try:
        return run(args)
    except ScrapeError as exc:
        LOGGER.error("%s", exc)
        return exc.exit_code
    except KeyboardInterrupt:
        LOGGER.error("Interrumpido por el usuario")
        return 130


if __name__ == "__main__":
    sys.exit(main())
