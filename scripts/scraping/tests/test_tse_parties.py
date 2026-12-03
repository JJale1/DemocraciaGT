#!/usr/bin/env python3
"""Pruebas unitarias del scraper base del TSE (sólo biblioteca estándar).

Ejecutar desde ``scripts/scraping``::

    python3 -m unittest discover -s tests -v
"""

from __future__ import annotations

import csv
import json
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

import tse_parties  # noqa: E402  (import tras ajustar sys.path)

FIXTURE = Path(__file__).resolve().parent / "fixture_tse.html"
BASE_URL = "https://www.tse.org.gt/"


def _offline_parties() -> tuple[tse_parties.Party, ...]:
    """Parsea el fixture y devuelve los partidos detectados."""
    return tse_parties.parse_parties(FIXTURE.read_text(encoding="utf-8"), BASE_URL)


class NormalizationTests(unittest.TestCase):
    """Normalización de texto, claves y siglas."""

    def test_normalize_key_quita_acentos_y_signos(self) -> None:
        self.assertEqual(
            tse_parties.normalize_key("  Visión con Valores, S.A.  "), "VISION CON VALORES S A"
        )

    def test_normalize_acronym_limpia_parentesis(self) -> None:
        self.assertEqual(tse_parties.normalize_acronym(" (une). "), "UNE")

    def test_acronym_from_href_deriva_siglas(self) -> None:
        casos = {
            "/publicaciones/op-partidos-politicos/pp-une": "UNE",
            "/publicaciones/op-partidos-politicos/pp-urng-maiz": "URNG-MAIZ",
            "/x/pp-partido-de-oportunidades-y-desarrollo": "POD",
        }
        for href, esperado in casos.items():
            with self.subTest(href=href):
                self.assertEqual(tse_parties._acronym_from_href(href), esperado)


class ParserTests(unittest.TestCase):
    """Extracción desde tablas, tarjetas y texto plano."""

    def test_fixture_extrae_al_menos_tres_partidos_con_siglas_y_url(self) -> None:
        parties = _offline_parties()
        self.assertGreaterEqual(len(parties), 3)
        completos = [p for p in parties if p.acronym and p.source_url]
        self.assertGreaterEqual(len(completos), 3)

    def test_fixture_deduplica_por_nombre_normalizado(self) -> None:
        claves = [tse_parties.normalize_key(p.name) for p in _offline_parties()]
        self.assertEqual(len(claves), len(set(claves)))
        self.assertEqual(claves.count("MOVIMIENTO SEMILLA"), 1)

    def test_fixture_ordena_alfabeticamente(self) -> None:
        claves = [tse_parties.normalize_key(p.name) for p in _offline_parties()]
        self.assertEqual(claves, sorted(claves))

    def test_fixture_respeta_estado_cancelado(self) -> None:
        cambio = next(p for p in _offline_parties() if "CAMBIO" in p.name.upper())
        self.assertEqual(cambio.status, "cancelado")

    def test_fixture_usa_siglas_de_la_tabla_y_del_slug(self) -> None:
        by_name = {tse_parties.normalize_key(p.name): p for p in _offline_parties()}
        self.assertEqual(by_name["UNIDAD NACIONAL DE LA ESPERANZA"].acronym, "UNE")
        self.assertEqual(
            by_name["VAMOS POR UNA GUATEMALA DIFERENTE"].acronym, "VAMOS"
        )

    def test_fallback_de_texto_plano(self) -> None:
        html_text = """
        <html><body><div>
        PARTIDO DEMOCRATA GUATEMALTECO — PDG
        MOVIMIENTO CIVICO NACIONAL — MCN
        </div></body></html>
        """
        parties = tse_parties.parse_parties(html_text, BASE_URL)
        self.assertEqual([p.acronym for p in parties], ["MCN", "PDG"])

    def test_html_sin_partidos_devuelve_tupla_vacia(self) -> None:
        self.assertEqual(tse_parties.parse_parties("<html><body>hola</body></html>", BASE_URL), ())

    def test_html_mal_formado_no_lanza_excepcion(self) -> None:
        html_text = "<table><tr><td><a href='/x/pp-une'>UNE<table><tr>"
        self.assertIsInstance(tse_parties.parse_parties(html_text, BASE_URL), tuple)


class OutputTests(unittest.TestCase):
    """Escritura de JSON, CSV y .gitignore."""

    def test_write_json_y_csv_usan_el_formato_acordado(self) -> None:
        parties = _offline_parties()
        with tempfile.TemporaryDirectory() as tmp:
            out_dir = Path(tmp) / "out"
            tse_parties.ensure_out_dir(out_dir)
            json_path = out_dir / tse_parties.JSON_FILENAME
            csv_path = out_dir / tse_parties.CSV_FILENAME
            tse_parties.write_json(
                json_path, tse_parties._build_payload(parties, "offline:fixture")
            )
            tse_parties.write_csv(csv_path, parties)

            payload = json.loads(json_path.read_text(encoding="utf-8"))
            self.assertEqual(payload["count"], len(parties))
            self.assertEqual(len(payload["parties"]), len(parties))
            self.assertEqual(
                set(payload["parties"][0]), {"name", "acronym", "status", "source_url"}
            )
            with csv_path.open(encoding="utf-8", newline="") as handle:
                rows = list(csv.reader(handle))
            self.assertEqual(tuple(rows[0]), tse_parties.CSV_HEADER)
            self.assertEqual(len(rows) - 1, len(parties))

    def test_ensure_gitignore_crea_y_no_duplica(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            scraper_dir = Path(tmp)
            out_dir = scraper_dir / "out"
            tse_parties.ensure_gitignore(scraper_dir, out_dir)
            tse_parties.ensure_gitignore(scraper_dir, out_dir)
            contenido = (scraper_dir / ".gitignore").read_text(encoding="utf-8")
            self.assertEqual(contenido.count("out/"), 1)

    def test_read_offline_html_falla_con_mensaje_controlado(self) -> None:
        with self.assertRaises(tse_parties.ScrapeError):
            tse_parties.read_offline_html(Path("/ruta/que/no/existe.html"))


class CompareTests(unittest.TestCase):
    """Comparación con la tabla political_parties."""

    def test_diff_detecta_faltantes_y_sobrantes(self) -> None:
        parties = _offline_parties()
        db_rows = [
            ("UNE", "Unidad Nacional de la Esperanza"),
            ("URNG", "Unidad Revolucionaria Nacional Guatemalteca"),
            ("XXX", "Partido Fantasma"),
        ]
        report = tse_parties.compare_with_db(parties, db_rows)
        self.assertEqual(report.db_count, 3)
        faltantes = {tse_parties.normalize_key(p.name) for p in report.missing_in_db}
        self.assertNotIn("UNIDAD NACIONAL DE LA ESPERANZA", faltantes)
        self.assertNotIn("UNIDAD REVOLUCIONARIA NACIONAL GUATEMALTECA", faltantes)
        self.assertIn("MOVIMIENTO SEMILLA", faltantes)
        self.assertEqual(report.extra_in_db, (("XXX", "Partido Fantasma"),))

    def test_read_db_csv_acepta_cabecera_espanola(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / "bd.csv"
            path.write_text(
                "siglas,nombre\nUNE,Unidad Nacional de la Esperanza\n", encoding="utf-8"
            )
            self.assertEqual(
                tse_parties.read_db_csv(path),
                [("UNE", "Unidad Nacional de la Esperanza")],
            )

    def test_read_db_csv_rechaza_cabecera_invalida(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / "bd.csv"
            path.write_text("columna,otra\n1,2\n", encoding="utf-8")
            with self.assertRaises(tse_parties.ScrapeError):
                tse_parties.read_db_csv(path)


if __name__ == "__main__":
    unittest.main(verbosity=2)
