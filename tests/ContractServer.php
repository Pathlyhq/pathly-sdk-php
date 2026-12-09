<?php

declare(strict_types=1);

namespace Pathly\Tests;

/**
 * Server simulated from the OpenAPI contract of the Pathly API.
 *
 * tests/fixtures/openapi.json holds the operations this SDK calls, taken from
 * the contract the API publishes (/public/openapi.json). Plugged in as the
 * client transport, the server refuses any call the contract does not
 * describe: unknown route or method, undeclared query parameter, malformed
 * path id, body field that is missing, unknown, of the wrong type or outside
 * its enum. A client that drifts from the API therefore fails here instead
 * of in production.
 */
final class ContractServer
{
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /** @var list<array{method: string, regex: string, op: array<string, mixed>}> */
    private array $routes = [];

    /** @var list<array{operationId: string, method: string, path: string, query: array<string, string>, headers: array<string, string>, body: mixed}> */
    public array $calls = [];

    /** @var list<string> */
    public array $violations = [];

    /** @var array<string, callable(array<string, mixed>): array{0: int, 1: mixed}|mixed> */
    private array $handlers = [];

    public function __construct()
    {
        $doc = json_decode((string) file_get_contents(__DIR__ . '/fixtures/openapi.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach ($doc['paths'] as $template => $item) {
            $regex = '#^' . preg_replace('#\{[^}]+\}#', '([^/]+)', $template) . '$#';
            foreach ($item as $method => $op) {
                $this->routes[] = ['method' => strtoupper($method), 'regex' => $regex, 'op' => $op];
            }
        }
    }

    /** @return list<string> */
    public function operationIds(): array
    {
        return array_map(static fn (array $r): string => $r['op']['operationId'], $this->routes);
    }

    /**
     * $handler receives the recorded call and returns the body, or
     * [status, body] to choose the status.
     */
    public function on(string $operationId, callable $handler): void
    {
        if (!in_array($operationId, $this->operationIds(), true)) {
            throw new \InvalidArgumentException($operationId . ' is not in the contract');
        }
        $this->handlers[$operationId] = $handler;
    }

    /** @return array{operationId: string, method: string, path: string, query: array<string, string>, headers: array<string, string>, body: mixed} */
    public function last(): array
    {
        return $this->calls[count($this->calls) - 1];
    }

    /**
     * Errors of $value against $schema, empty when it conforms. Objects are
     * decoded as stdClass so that a JSON list is never taken for an object.
     *
     * @param array<string, mixed> $schema
     * @return list<string>
     */
    public static function validate(mixed $value, array $schema, string $at = 'body'): array
    {
        if ($value === null) {
            return ($schema['nullable'] ?? false) ? [] : [$at . ': null not allowed'];
        }
        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            return [$at . ': value not in enum'];
        }
        switch ($schema['type'] ?? null) {
            case 'string':
                if (!is_string($value)) {
                    return [$at . ': string expected'];
                }

                return self::format($value, $schema['format'] ?? null, $at);
            case 'integer':
                return is_int($value) ? [] : [$at . ': integer expected'];
            case 'number':
                return is_int($value) || is_float($value) ? [] : [$at . ': number expected'];
            case 'boolean':
                return is_bool($value) ? [] : [$at . ': boolean expected'];
            case 'array':
                if (!is_array($value) || !array_is_list($value)) {
                    return [$at . ': array expected'];
                }
                $errors = [];
                foreach ($value as $i => $item) {
                    array_push($errors, ...self::validate($item, $schema['items'] ?? [], $at . '.' . $i));
                }

                return $errors;
            case 'object':
                if (!$value instanceof \stdClass) {
                    return [$at . ': object expected'];
                }
                $props = $schema['properties'] ?? [];
                $fields = get_object_vars($value);
                $errors = [];
                foreach ($schema['required'] ?? [] as $key) {
                    if (!array_key_exists($key, $fields)) {
                        $errors[] = $at . '.' . $key . ': required';
                    }
                }
                foreach ($fields as $key => $item) {
                    if (isset($props[$key])) {
                        array_push($errors, ...self::validate($item, $props[$key], $at . '.' . $key));
                    } elseif (($schema['additionalProperties'] ?? true) === false) {
                        $errors[] = $at . '.' . $key . ': not in the contract';
                    }
                }

                return $errors;
        }

        return [];
    }

    /** @return list<string> */
    private static function format(string $value, ?string $format, string $at): array
    {
        $ok = match ($format) {
            'uuid' => preg_match(self::UUID, $value) === 1,
            'email' => preg_match('/^[^@\s]+@[^@\s]+$/', $value) === 1,
            'date-time' => preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/', $value) === 1,
            'uri' => preg_match('#^https?://#', $value) === 1,
            default => true,
        };

        return $ok ? [] : [$at . ': not a ' . $format];
    }

    /**
     * The client transport.
     *
     * @param array<string, string> $headers
     * @return array{status:int, body:string, headers:array<string, string>}
     */
    public function __invoke(string $method, string $url, array $headers, ?string $body, float $timeout): array
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $route = null;
        $values = [];
        foreach ($this->routes as $r) {
            if ($r['method'] === $method && preg_match($r['regex'], $path, $m) === 1) {
                $route = $r;
                $values = array_slice($m, 1);
                break;
            }
        }
        if ($route === null) {
            return $this->reject($method, $path, 'operation not in the contract');
        }
        if (($headers['Authorization'] ?? '') !== 'Bearer test-token') {
            return ['status' => 401, 'body' => '{"error":"unauthorized"}', 'headers' => []];
        }
        $op = $route['op'];
        $params = $op['parameters'] ?? [];
        $errors = [];
        $pathParams = array_values(array_filter($params, static fn (array $p): bool => $p['in'] === 'path'));
        foreach ($pathParams as $i => $p) {
            array_push($errors, ...self::validate(rawurldecode($values[$i] ?? ''), $p['schema'] ?? [], 'path.' . $p['name']));
        }
        foreach ($query as $key => $value) {
            $declared = null;
            foreach ($params as $p) {
                if ($p['in'] === 'query' && $p['name'] === $key) {
                    $declared = $p;
                }
            }
            if ($declared === null) {
                $errors[] = 'query.' . $key . ': not in the contract';
                continue;
            }
            $schema = $declared['schema'] ?? [];
            $typed = ($schema['type'] ?? null) === 'integer' && ctype_digit((string) $value) ? (int) $value : $value;
            array_push($errors, ...self::validate($typed, $schema, 'query.' . $key));
        }
        if (isset($headers['Idempotency-Key'])) {
            $declared = array_filter($params, static fn (array $p): bool => $p['in'] === 'header' && $p['name'] === 'Idempotency-Key');
            if ($declared === []) {
                $errors[] = 'header Idempotency-Key: not in the contract';
            }
        }

        $decoded = null;
        if ($body !== null && $body !== '') {
            try {
                $decoded = json_decode($body, false, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $errors[] = 'body: not JSON';
            }
        }
        $schema = $op['requestBody']['content']['application/json']['schema'] ?? null;
        $hasBody = $body !== null && $body !== '';
        if ($schema !== null && !$hasBody) {
            $errors[] = 'body: required';
        } elseif ($schema === null && $hasBody) {
            $errors[] = 'body: the operation takes none';
        } elseif ($schema !== null) {
            array_push($errors, ...self::validate($decoded, $schema));
        }
        if ($errors !== []) {
            return $this->reject($method, $path, implode('; ', $errors));
        }

        $call = [
            'operationId' => $op['operationId'],
            'method' => $method,
            'path' => $path,
            'query' => array_map('strval', $query),
            'headers' => $headers,
            'body' => $hasBody ? json_decode((string) $body, true) : null,
        ];
        $this->calls[] = $call;
        $handler = $this->handlers[$op['operationId']] ?? null;
        $out = $handler !== null ? $handler($call) : [];
        $status = $this->success($op);
        if (is_array($out) && array_key_exists(0, $out) && is_int($out[0]) && count($out) === 2) {
            [$status, $out] = $out;
        }

        return ['status' => $status, 'body' => json_encode($out === [] ? new \stdClass() : $out, JSON_THROW_ON_ERROR), 'headers' => []];
    }

    /** @param array<string, mixed> $op */
    private function success(array $op): int
    {
        foreach (array_keys($op['responses']) as $code) {
            if (str_starts_with((string) $code, '2')) {
                return (int) $code;
            }
        }

        return 200;
    }

    /** @return array{status:int, body:string, headers:array<string, string>} */
    private function reject(string $method, string $path, string $message): array
    {
        $this->violations[] = $method . ' ' . $path . ': ' . $message;

        return ['status' => 400, 'body' => json_encode(['error' => $message], JSON_THROW_ON_ERROR), 'headers' => []];
    }
}
