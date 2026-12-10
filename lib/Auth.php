<?php
declare(strict_types=1);

class Auth
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            $sessDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'sessions';
            if (!is_dir($sessDir)) {
                mkdir($sessDir, 0755, true);
            }
            session_save_path($sessDir);
            session_set_cookie_params([
                'httponly' => true,
                'samesite' => 'Lax',
                'path' => '/',
            ]);
            session_start();
        }
    }

    public static function user(PDO $pdo): ?array
    {
        self::startSession();
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        $stmt = $pdo->prepare('SELECT id, name, email, role, avatar_color, is_active, created_at FROM users WHERE id = ? AND is_active = 1');
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        if (!$user) {
            self::logout();
            return null;
        }
        return $user;
    }

    public static function login(PDO $pdo, string $email, string $password): ?array
    {
        self::startSession();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE LOWER(email) = LOWER(?) AND is_active = 1');
        $stmt->execute([trim($email)]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            return null;
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['role'] = $user['role'];

        unset($user['password_hash']);
        return $user;
    }

    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public static function requireAuth(PDO $pdo): array
    {
        $user = self::user($pdo);
        if (!$user) {
            self::jsonError('Please sign in first.', 401);
        }
        return $user;
    }

    public static function requireRole(PDO $pdo, array $allowedRoles): array
    {
        $user = self::requireAuth($pdo);
        if (!in_array($user['role'], $allowedRoles, true)) {
            self::jsonError('Access denied. Your role does not have permission for this action.', 403);
        }
        return $user;
    }

    public static function jsonError(string $message, int $code = 400): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function jsonSuccess(array $data = [], int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge(['ok' => true], $data), JSON_UNESCAPED_UNICODE);
        exit;
    }
}
