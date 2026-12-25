<?php

declare(strict_types=1);

namespace Flimmer;

use RuntimeException;

/**
 * An error the API reports to the client in the common format
 * { "error": { "code", "message", "fields" } } with a matching HTTP status.
 * Messages are German because the app shows them to the user.
 */
final class ApiError extends RuntimeException
{
    /** @param array<string, string> $fields field name => message */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $fields = [],
        /** @var array<string, string> extra response headers, e.g. Allow */
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }

    public static function badRequest(string $message = 'Die Anfrage ist ungültig.'): self
    {
        return new self(400, 'bad_request', $message);
    }

    public static function invalidJson(): self
    {
        return new self(400, 'invalid_json', 'Die Anfrage enthält kein gültiges JSON-Objekt.');
    }

    /** @param array<string, string> $fields */
    public static function validation(array $fields): self
    {
        return new self(422, 'validation_failed', 'Bitte prüfe die markierten Felder.', $fields);
    }

    public static function notFound(string $message = 'Nicht gefunden.'): self
    {
        return new self(404, 'not_found', $message);
    }

    /** @param list<string> $allowed */
    public static function methodNotAllowed(array $allowed): self
    {
        return new self(405, 'method_not_allowed', 'Diese Aktion ist hier nicht möglich.', [], ['Allow' => implode(', ', $allowed)]);
    }

    public static function notAuthenticated(): self
    {
        return new self(401, 'not_authenticated', 'Bitte melde dich an.');
    }

    public static function forbiddenOrigin(): self
    {
        return new self(403, 'forbidden_origin', 'Die Anfrage kommt nicht von der App und wurde abgelehnt.');
    }

    public static function unsupportedMediaType(): self
    {
        return new self(415, 'unsupported_media_type', 'Daten müssen als JSON gesendet werden.');
    }

    public static function payloadTooLarge(): self
    {
        return new self(413, 'payload_too_large', 'Die Anfrage ist zu groß.');
    }

    public static function notSetUp(): self
    {
        return new self(503, 'not_set_up', 'Die App ist noch nicht eingerichtet.');
    }

    public static function internal(): self
    {
        return new self(500, 'internal', 'Auf dem Server ist ein Fehler aufgetreten. Bitte versuche es später erneut.');
    }

    /** @return array{error: array{code: string, message: string, fields: object}} */
    public function toArray(): array
    {
        return ['error' => [
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
            'fields' => (object) $this->fields,
        ]];
    }
}
