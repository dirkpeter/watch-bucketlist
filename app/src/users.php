<?php

declare(strict_types=1);

namespace Flimmer;

/**
 * Users: rules for names and passwords (shared with setup.php).
 */
final class Users
{
    /** NIST SP 800-63B-4 asks for 15 characters when the password is the only factor. */
    public const int MIN_PASSWORD_LENGTH = 15;

    /** bcrypt only uses the first 72 bytes; MAX_PASSWORD_BYTES makes sure nothing is cut off. */
    public const int MAX_PASSWORD_LENGTH = 64;

    public const int MAX_PASSWORD_BYTES = 72;

    /** Local list of common passwords (lower case, 15 to 64 characters). */
    private const string COMMON_PASSWORDS_FILE = __DIR__ . '/../resources/common-passwords.txt';

    /** @var array<string, true>|null */
    private static ?array $commonPasswords = null;

    public const string USERNAME_PATTERN = '/^[\p{L}\p{N}._-]{3,50}$/u';

    public static function usernameError(string $username): ?string
    {
        return preg_match(self::USERNAME_PATTERN, $username)
            ? null
            : 'Der Benutzername braucht 3 bis 50 Zeichen (Buchstaben, Ziffern, Punkt, Binde- oder Unterstrich).';
    }

    /**
     * Rules for a new password (not for logging in with an existing one):
     * length, byte limit of bcrypt, not a common password, not containing the
     * user name. Existing shorter passwords stay valid until they are changed.
     */
    public static function passwordError(string $password, ?string $username = null): ?string
    {
        $length = mb_strlen($password);
        if ($length < self::MIN_PASSWORD_LENGTH) {
            return 'Das Passwort braucht mindestens ' . self::MIN_PASSWORD_LENGTH . ' Zeichen.';
        }
        if ($length > self::MAX_PASSWORD_LENGTH) {
            return 'Das Passwort darf höchstens ' . self::MAX_PASSWORD_LENGTH . ' Zeichen haben.';
        }
        if (strlen($password) > self::MAX_PASSWORD_BYTES) {
            return 'Das Passwort ist zu lang: Umlaute und Emojis brauchen mehr Platz als andere Zeichen. Bitte wähle ein kürzeres.';
        }
        $lower = mb_strtolower($password);
        if (count(array_unique(mb_str_split($lower))) < 4 || isset(self::commonPasswords()[$lower])) {
            return 'Dieses Passwort ist zu leicht zu erraten. Bitte wähle ein anderes.';
        }
        $name = mb_strtolower(trim((string) $username));
        if (mb_strlen($name) >= 3 && str_contains($lower, $name)) {
            return 'Das Passwort darf den Benutzernamen nicht enthalten.';
        }

        return null;
    }

    /** @return array<string, true> */
    private static function commonPasswords(): array
    {
        if (self::$commonPasswords === null) {
            $lines = file(self::COMMON_PASSWORDS_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            $lines = array_filter($lines, static fn (string $line): bool => !str_starts_with($line, '#'));
            self::$commonPasswords = array_fill_keys($lines, true);
        }

        return self::$commonPasswords;
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }
}
