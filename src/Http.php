<?php
declare(strict_types=1);

/** Error that is safe to show to the client. Converted to a JSON response. */
final class ApiException extends Exception
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = []
    ) {
        parent::__construct($message);
    }
}

final class Request
{
    public readonly string $method;
    public readonly string $path;
    public readonly array $query;
    private ?array $json = null;

    public function __construct()
    {
        $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        // Strip the "/api" prefix so routes are written as /products, /stock-movements ...
        $this->path = '/' . trim(preg_replace('#^/api#', '', $uri), '/');
        $this->query = $_GET;
    }

    /** Decoded JSON body. Writes must be application/json (also a basic CSRF guard). */
    public function json(): array
    {
        if ($this->json !== null) {
            return $this->json;
        }
        $type = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
        if (!str_starts_with($type, 'application/json')) {
            throw new ApiException(415, 'UNSUPPORTED_MEDIA_TYPE', 'Content-Type must be application/json.');
        }
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            throw new ApiException(400, 'EMPTY_BODY', 'Request body is empty.');
        }
        if (strlen($raw) > 100_000) {
            throw new ApiException(413, 'PAYLOAD_TOO_LARGE', 'Request body is too large.');
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new ApiException(400, 'INVALID_JSON', 'Request body is not valid JSON.');
        }
        return $this->json = $data;
    }
}

final class Response
{
    public static function send(int $status, array $payload): never
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        exit;
    }

    public static function ok(mixed $data, int $status = 200, array $meta = []): never
    {
        $body = ['success' => true, 'data' => $data];
        if ($meta) {
            $body['meta'] = $meta;
        }
        self::send($status, $body);
    }

    public static function error(int $status, string $code, string $message, array $details = []): never
    {
        $err = ['code' => $code, 'message' => $message];
        if ($details) {
            $err['details'] = $details;
        }
        self::send($status, ['success' => false, 'error' => $err]);
    }
}
