<?php
/**
 * User Model
 *
 * Handles user lookups, secure password_hash()/password_verify() storage,
 * brute-force lockout tracking (5 failures -> 15 min lock), and admin stats.
 */

declare(strict_types=1);

class User
{
    private const MAX_FAILED_ATTEMPTS = 5;
    private const LOCKOUT_MINUTES = 15;

    /**
     * Find a user by ID without returning their password hash.
     */
    public static function find(int $id): ?array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'SELECT id, name, email, phone, university, role, failed_attempts, locked_until,
                    (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked,
                    created_at
             FROM users
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $user = $stmt->fetch();

        return $user !== false ? $user : null;
    }

    /**
     * Find a user by email (includes password_hash and lockout columns for login).
     */
    public static function findByEmail(string $email): ?array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'SELECT id, name, email, phone, university, password_hash, role, failed_attempts, locked_until,
                    (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked,
                    created_at
             FROM users
             WHERE email = ?
             LIMIT 1'
        );
        $stmt->execute([strtolower(trim($email))]);
        $user = $stmt->fetch();

        return $user !== false ? $user : null;
    }

    /**
     * Register a new student account with password_hash() and 'buyer' or 'seller' role.
     */
    public static function create(
        string $name,
        string $email,
        string $password,
        string $role = 'buyer',
        ?string $university = null
    ): int {
        $pdo = Database::pdo();
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $safeRole = in_array($role, ['buyer', 'seller'], true) ? $role : 'buyer';
        $cleanUni = ($university !== null && trim($university) !== '')
            ? mb_substr(trim($university), 0, 150, 'UTF-8')
            : null;

        $stmt = $pdo->prepare(
            'INSERT INTO users (name, email, university, password_hash, role)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            trim($name),
            strtolower(trim($email)),
            $cleanUni,
            $hash,
            $safeRole,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Find a user by their linked Google subject ID.
     */
    public static function findByGoogleId(string $googleId): ?array
    {
        $cleanId = trim($googleId);
        if ($cleanId === '') {
            return null;
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'SELECT id, name, email, google_id, phone, university, role, failed_attempts, locked_until,
                    (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked,
                    created_at
             FROM users
             WHERE google_id = ?
             LIMIT 1'
        );
        $stmt->execute([$cleanId]);
        $user = $stmt->fetch();

        return $user !== false ? $user : null;
    }

    /**
     * Register a new student account from a verified Google OAuth profile.
     * Generates an unusable random password_hash and enforces 'buyer' or 'seller' role.
     */
    public static function createFromGoogle(
        string $name,
        string $email,
        string $googleId,
        string $role = 'buyer',
        ?string $phone = null
    ): int {
        $pdo = Database::pdo();
        $randomHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        $safeRole = in_array($role, ['buyer', 'seller'], true) ? $role : 'buyer';
        $cleanName = mb_substr(trim($name), 0, 100, 'UTF-8');
        $cleanPhone = ($phone !== null && trim($phone) !== '') ? trim($phone) : null;

        $stmt = $pdo->prepare(
            'INSERT INTO users (name, email, google_id, phone, password_hash, role)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $cleanName !== '' ? $cleanName : 'Student',
            strtolower(trim($email)),
            trim($googleId),
            $cleanPhone,
            $randomHash,
            $safeRole,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Link a Google subject ID to an existing local user account.
     */
    public static function linkGoogleId(int $userId, string $googleId): void
    {
        $cleanId = trim($googleId);
        if ($cleanId === '') {
            return;
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'UPDATE users SET google_id = ? WHERE id = ? AND (google_id IS NULL OR google_id = ?)'
        );
        $stmt->execute([$cleanId, $userId, $cleanId]);
    }

    /**
     * Validate and normalize an optional university name (max 150 chars).
     * Returns ['university' => ?string, 'error' => ?string].
     */
    public static function validateUniversity($rawUniversity): array
    {
        $uni = is_string($rawUniversity) ? trim($rawUniversity) : '';
        if ($uni === '') {
            return ['university' => null, 'error' => null];
        }
        if (mb_strlen($uni, 'UTF-8') > 150) {
            return ['university' => null, 'error' => 'University name must be 150 characters or fewer.'];
        }
        return ['university' => $uni, 'error' => null];
    }

    /**
     * Validate and normalize an optional phone number (digits, +, spaces; max 20 chars).
     * Returns ['phone' => ?string, 'error' => ?string].
     */
    public static function validatePhone($rawPhone): array
    {
        if ($rawPhone === null) {
            return ['phone' => null, 'error' => null];
        }

        if (!is_scalar($rawPhone) || is_bool($rawPhone)) {
            return ['phone' => null, 'error' => 'Phone number must be valid text.'];
        }

        $trimmed = trim((string) $rawPhone);
        if ($trimmed === '') {
            return ['phone' => null, 'error' => null];
        }

        if (mb_strlen($trimmed) > 20) {
            return ['phone' => null, 'error' => 'Phone number must be 20 characters or fewer.'];
        }

        if (!preg_match('/^[0-9+ ]+$/', $trimmed) || !preg_match('/[0-9]/', $trimmed)) {
            return ['phone' => null, 'error' => 'Phone number may only contain digits, +, and spaces.'];
        }

        return ['phone' => $trimmed, 'error' => null];
    }

    /**
     * Update a user's display name, optional phone number, and optional non-admin role.
     */
    public static function updateProfile(
        int $id,
        string $name,
        ?string $phone = null,
        ?string $role = null,
        ?string $university = null
    ): bool {
        $pdo = Database::pdo();
        $cleanPhone = ($phone !== null && trim($phone) !== '') ? trim($phone) : null;
        $cleanUni = ($university !== null && trim($university) !== '')
            ? mb_substr(trim($university), 0, 150, 'UTF-8')
            : null;
        if ($role !== null && in_array($role, ['buyer', 'seller'], true)) {
            $stmt = $pdo->prepare("UPDATE users SET name = ?, phone = ?, university = ?, role = ? WHERE id = ? AND role <> 'admin'");
            return $stmt->execute([trim($name), $cleanPhone, $cleanUni, $role, $id]);
        }

        $stmt = $pdo->prepare('UPDATE users SET name = ?, phone = ?, university = ? WHERE id = ?');

        return $stmt->execute([trim($name), $cleanPhone, $cleanUni, $id]);
    }

    /**
     * Update a user's display name.
     */
    public static function updateName(int $id, string $name): bool
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('UPDATE users SET name = ? WHERE id = ?');

        return $stmt->execute([trim($name), $id]);
    }

    /**
     * Hash and save a new password for the given user ID.
     */
    public static function updatePassword(int $id, string $newPassword): bool
    {
        $pdo = Database::pdo();
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');

        return $stmt->execute([$hash, $id]);
    }

    /**
     * Verify a user's current password by ID (used when changing password in profile).
     */
    public static function verifyPassword(int $id, string $password): bool
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row !== false && password_verify($password, $row['password_hash']);
    }

    /**
     * Return true if the user's account is currently inside a lockout window.
     * Comparison runs purely in MySQL via locked_until > NOW() to prevent clock/timezone drift.
     */
    public static function isLocked(array $user): bool
    {
        if (array_key_exists('is_locked', $user)) {
            return (int) $user['is_locked'] === 1;
        }

        if (empty($user['locked_until']) || empty($user['id'])) {
            return false;
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'SELECT 1
             FROM users
             WHERE id = ?
               AND locked_until IS NOT NULL
               AND locked_until > NOW()
             LIMIT 1'
        );
        $stmt->execute([(int) $user['id']]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Increment failed login attempts; on the 5th failure lock for 15 minutes
     * and reset the attempt counter to 0.
     */
    public static function recordFailure(array $user): void
    {
        $pdo = Database::pdo();
        $userId = (int) $user['id'];
        $attempts = (int) ($user['failed_attempts'] ?? 0) + 1;

        if ($attempts >= self::MAX_FAILED_ATTEMPTS) {
            $stmt = $pdo->prepare(
                'UPDATE users
                 SET failed_attempts = 0, locked_until = DATE_ADD(NOW(), INTERVAL ? MINUTE)
                 WHERE id = ?'
            );
            $stmt->execute([self::LOCKOUT_MINUTES, $userId]);
            return;
        }

        $stmt = $pdo->prepare(
            'UPDATE users SET failed_attempts = ?, locked_until = NULL WHERE id = ?'
        );
        $stmt->execute([$attempts, $userId]);
    }

    /**
     * Clear any failed login attempts and lockout timestamp after a successful login.
     */
    public static function resetFailures(int $id): void
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = ?'
        );
        $stmt->execute([$id]);
    }

    /**
     * List all registered users along with how many books each user owns.
     */
    public static function all(): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->query(
            'SELECT u.id, u.name, u.email, u.role, u.locked_until, u.created_at,
                    COUNT(b.id) AS book_count
             FROM users u
             LEFT JOIN books b ON b.owner_id = u.id
             GROUP BY u.id
             ORDER BY u.created_at DESC, u.id DESC'
        );

        return $stmt->fetchAll();
    }

    /**
     * Count total registered users.
     */
    public static function count(): int
    {
        $pdo = Database::pdo();
        $stmt = $pdo->query('SELECT COUNT(*) FROM users');

        return (int) $stmt->fetchColumn();
    }
}
