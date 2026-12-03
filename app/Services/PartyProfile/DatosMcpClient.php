<?php

declare(strict_types=1);

namespace App\Services\PartyProfile;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente mínimo del servidor MCP remoto de datosmcp (HTTP con streaming, sin
 * sesiones OAuth) para la herramienta `party_profile` (perfiles de partidos
 * políticos de Guatemala: registro en el TSE, secretaría general, afiliados,
 * diputados y candidatos registrados desde enero de 2027).
 *
 * Autenticación: OAuth 2.1 (lo hace el cliente MCP) o, desde un agente, una clave
 * API en la cabecera `x-api-key` (o `Authorization: Bearer dmk_…`), guardada en
 * `DATOSMCP_API_KEY`.
 *
 * El protocolo es JSON-RPC 2.0 sobre HTTP: `initialize` → `notifications/initialized`
 * → `tools/list` → `tools/call`. Las respuestas llegan como JSON o como
 * `text/event-stream` (ambos formatos se interpretan aquí).
 */
final class DatosMcpClient
{
    private ?string $sessionId = null;

    private int $nextId = 1;

    /** @var array<string, mixed>|null Esquema del último `tools/list`. */
    private ?array $toolSchema = null;

    public function __construct(
        private readonly string $serverUrl,
        private readonly ?string $apiKey = null,
        private readonly int $timeout = 30,
    ) {}

    /**
     * Llama a una herramienta y devuelve el contenido decodificado:
     * array si la respuesta es JSON, texto en caso contrario.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>|list<mixed>|string
     */
    public function call(string $tool, array $arguments): array|string
    {
        $this->initialize();

        $payload = $this->request([
            'jsonrpc' => '2.0',
            'id' => $this->nextId++,
            'method' => 'tools/call',
            'params' => [
                'name' => $tool,
                'arguments' => $arguments,
            ],
        ]);

        if (isset($payload['error'])) {
            throw new RuntimeException(sprintf(
                'El servidor MCP devolvió un error: %s',
                is_string($payload['error']['message'] ?? null) ? $payload['error']['message'] : json_encode($payload['error']),
            ));
        }

        $result = $payload['result'] ?? null;

        if (! is_array($result)) {
            throw new RuntimeException('Respuesta inesperada del servidor MCP (sin `result`).');
        }

        if (! empty($result['isError'])) {
            throw new RuntimeException('party_profile devolvió un error: '.$this->contentText($result));
        }

        $decoded = $this->decodeContent($result['content'] ?? []);

        if ($decoded === '') {
            throw new RuntimeException('party_profile devolvió una respuesta vacía.');
        }

        return $decoded;
    }

    /**
     * Argumentos de la herramienta: se leen del `inputSchema` publicado por el
     * servidor, así el comando no depende del nombre exacto del parámetro
     * (`party`, `name`, `query`…).
     *
     * @param  array<string, mixed>  $hints  Valores por nombre (p. ej. name, acronym)
     * @return array<string, mixed>
     */
    public function argumentsFor(string $tool, array $hints): array
    {
        $properties = $this->schema($tool);

        if ($properties === []) {
            // Sin esquema: llamada sin argumentos. La herramienta documenta que en ese
            // caso devuelve el listado de partidos registrados.
            return [];
        }

        $arguments = [];
        $used = [];

        foreach (['party', 'party_name', 'name', 'q', 'query', 'search', 'acronym', 'sigla'] as $key) {
            if (isset($properties[$key]) && isset($hints[$key === 'acronym' || $key === 'sigla' ? 'acronym' : 'name'])) {
                $arguments[$key] = $hints[$key === 'acronym' || $key === 'sigla' ? 'acronym' : 'name'];
                $used[] = $key;
            }
        }

        if ($arguments === []) {
            // Primer campo de texto del esquema: con él se pide el perfil.
            foreach ($properties as $key => $schema) {
                $type = is_array($schema) ? ($schema['type'] ?? 'string') : 'string';
                if (is_string($type) && str_contains($type, 'string')) {
                    $arguments[$key] = $hints['name'] ?? reset($hints);

                    break;
                }
            }
        }

        return array_filter($arguments, static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * Propiedades del `inputSchema` de una herramienta (vacío si no está expuesto).
     *
     * @return array<string, mixed>
     */
    public function schema(string $tool): array
    {
        if ($this->toolSchema !== null) {
            return $this->toolSchema;
        }

        $this->initialize();

        try {
            $payload = $this->request([
                'jsonrpc' => '2.0',
                'id' => $this->nextId++,
                'method' => 'tools/list',
                'params' => [],
            ]);
        } catch (RuntimeException) {
            $this->toolSchema = [];

            return [];
        }

        $tools = is_array($payload['result']['tools'] ?? null) ? $payload['result']['tools'] : [];

        foreach ($tools as $definition) {
            if (($definition['name'] ?? null) === $tool) {
                $properties = $definition['inputSchema']['properties'] ?? [];
                $this->toolSchema = is_array($properties) ? $properties : [];

                return $this->toolSchema;
            }
        }

        $this->toolSchema = [];

        return [];
    }

    private function initialize(): void
    {
        if ($this->sessionId !== null) {
            return;
        }

        $payload = $this->request([
            'jsonrpc' => '2.0',
            'id' => $this->nextId++,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-06-18',
                'capabilities' => new \stdClass,
                'clientInfo' => [
                    'name' => 'DemocraciaGT',
                    'version' => '1.0',
                ],
            ],
        ], true);

        if (isset($payload['error'])) {
            throw new RuntimeException(sprintf(
                'No se pudo inicializar la sesión MCP: %s',
                is_string($payload['error']['message'] ?? null) ? $payload['error']['message'] : json_encode($payload['error']),
            ));
        }

        if ($this->sessionId !== null) {
            $this->notify('notifications/initialized');
        }
    }

    private function notify(string $method): void
    {
        try {
            $this->rawPost([
                'jsonrpc' => '2.0',
                'method' => $method,
                'params' => new \stdClass,
            ]);
        } catch (RuntimeException) {
            // Algunos servidores stateless no exigen la notificación previa.
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function request(array $payload, bool $captureSession = false): array
    {
        $response = $this->rawPost($payload);

        if ($captureSession) {
            $session = $response->header('mcp-session-id');
            if (is_string($session) && $session !== '') {
                $this->sessionId = $session;
            }
        }

        $body = $response->body();

        if (str_contains(strtolower((string) $response->header('content-type')), 'text/event-stream')) {
            $body = $this->fromEventStream($body);
        }

        $decoded = json_decode($body, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Respuesta no JSON del servidor MCP: '.mb_substr($body, 0, 300));
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function rawPost(array $payload): Response
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json, text/event-stream',
        ];

        if ($this->apiKey !== null && $this->apiKey !== '') {
            $headers['x-api-key'] = $this->apiKey;
        }

        if ($this->sessionId !== null) {
            $headers['mcp-session-id'] = $this->sessionId;
        }

        try {
            $response = Http::withHeaders($headers)
                ->withOptions(['stream' => false])
                ->timeout($this->timeout)
                ->post($this->serverUrl, $payload);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Sin conexión con '.$this->serverUrl.': '.$exception->getMessage(), 0, $exception);
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new RuntimeException(sprintf(
                '%s rechazó la petición (HTTP %d): %s. Configura la clave de datosmcp en DATOSMCP_API_KEY (o ejecuta con --file=… para trabajar sin red).',
                $this->serverUrl,
                $response->status(),
                trim(mb_substr($response->body(), 0, 240)),
            ));
        }

        if ($response->serverError()) {
            throw new RuntimeException(sprintf(
                'El servidor MCP respondió %d: %s',
                $response->status(),
                trim(mb_substr($response->body(), 0, 240)),
            ));
        }

        return $response;
    }

    /** Extrae el último mensaje `data:` de un stream SSE. */
    private function fromEventStream(string $body): string
    {
        $last = '';

        foreach (preg_split('/\r?\n/', $body) as $line) {
            if (str_starts_with($line, 'data:')) {
                $candidate = trim(substr($line, 5));
                if ($candidate !== '') {
                    $last = $candidate;
                }
            }
        }

        return $last !== '' ? $last : $body;
    }

    /**
     * @param  array<int, mixed>  $content
     * @return array<string, mixed>|list<mixed>|string
     */
    private function decodeContent(array $content): array|string
    {
        $text = '';

        foreach ($content as $block) {
            if (! is_array($block)) {
                continue;
            }

            if (($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            } elseif (is_array($block['json'] ?? null)) {
                return $block['json'];
            }
        }

        if ($text === '') {
            return '';
        }

        $trimmed = trim($text);
        if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return $text;
    }

    /** @param array<string, mixed> $result */
    private function contentText(array $result): string
    {
        $content = is_array($result['content'] ?? null) ? $result['content'] : [];
        $text = '';

        foreach ($content as $block) {
            if (is_array($block) && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }

        return $text !== '' ? trim($text) : (json_encode($result, JSON_UNESCAPED_UNICODE) ?: 'sin detalle');
    }
}
