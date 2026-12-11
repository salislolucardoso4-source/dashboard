<?php
declare(strict_types=1);

class Database
{
    private static ?PDO $instance = null;
    private static string $driver = 'sqlite';

    public static function getDriver(): string
    {
        return self::$driver;
    }

    public static function isMysql(): bool
    {
        return self::$driver === 'mysql';
    }

    private static function loadConfig(): array
    {
        $envFile = __DIR__ . DIRECTORY_SEPARATOR . 'env.php';
        $fileCfg = is_file($envFile) ? (require $envFile) : [];
        if (!is_array($fileCfg)) {
            $fileCfg = [];
        }

        return [
            'DB_DRIVER' => getenv('DB_DRIVER') ?: ($fileCfg['DB_DRIVER'] ?? 'sqlite'),
            'DB_HOST'   => getenv('DB_HOST') ?: ($fileCfg['DB_HOST'] ?? '127.0.0.1'),
            'DB_PORT'   => getenv('DB_PORT') ?: ($fileCfg['DB_PORT'] ?? '3306'),
            'DB_NAME'   => getenv('DB_NAME') ?: ($fileCfg['DB_NAME'] ?? ''),
            'DB_USER'   => getenv('DB_USER') ?: ($fileCfg['DB_USER'] ?? ''),
            'DB_PASS'   => getenv('DB_PASS') !== false ? getenv('DB_PASS') : ($fileCfg['DB_PASS'] ?? ''),
        ];
    }

    public static function getConnection(): PDO
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $cfg = self::loadConfig();
        $driver = strtolower((string) $cfg['DB_DRIVER']);

        if ($driver === 'mysql' && !empty($cfg['DB_NAME'])) {
            self::$driver = 'mysql';
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $cfg['DB_HOST'],
                $cfg['DB_PORT'],
                $cfg['DB_NAME']
            );
            $pdo = new PDO($dsn, (string) $cfg['DB_USER'], (string) $cfg['DB_PASS'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            self::$instance = $pdo;
        } else {
            self::$driver = 'sqlite';
            $dataDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
            if (!is_dir($dataDir)) {
                mkdir($dataDir, 0755, true);
            }
            $dbPath = $dataDir . DIRECTORY_SEPARATOR . 'monitor.sqlite';
            $pdo = new PDO('sqlite:' . $dbPath);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $pdo->exec('PRAGMA foreign_keys = ON;');
            $pdo->exec('PRAGMA journal_mode = WAL;');
            self::$instance = $pdo;
        }

        self::migrate($pdo);
        self::upgradeSchema($pdo);
        self::seedIfEmpty($pdo);
        self::seedSecurityIfEmpty($pdo);

        return self::$instance;
    }

    private static function migrate(PDO $pdo): void
    {
        if (self::isMysql()) {
            self::migrateMysql($pdo);
        } else {
            self::migrateSqlite($pdo);
        }
    }

    private static function upgradeSchema(PDO $pdo): void
    {
        $newCols = [
            'email_address'      => self::isMysql() ? 'VARCHAR(190) NULL' : 'TEXT NULL',
            'webmail_url'        => self::isMysql() ? 'VARCHAR(500) NULL' : 'TEXT NULL',
            'webmail_status'     => self::isMysql() ? "VARCHAR(20) DEFAULT 'unknown'" : "TEXT DEFAULT 'unknown'",
            'webmail_http_code'  => self::isMysql() ? 'INT NULL' : 'INTEGER NULL',
            'webmail_latency_ms' => self::isMysql() ? 'INT NULL' : 'INTEGER NULL',
        ];

        $existing = [];
        if (self::isMysql()) {
            $rows = $pdo->query('SHOW COLUMNS FROM email_monitors')->fetchAll();
            foreach ($rows as $r) {
                $existing[$r['Field']] = true;
            }
        } else {
            $rows = $pdo->query('PRAGMA table_info(email_monitors)')->fetchAll();
            foreach ($rows as $r) {
                $existing[$r['name']] = true;
            }
        }

        foreach ($newCols as $col => $def) {
            if (!isset($existing[$col])) {
                $pdo->exec("ALTER TABLE email_monitors ADD COLUMN {$col} {$def}");
            }
        }
    }

    private static function migrateMysql(PDO $pdo): void
    {
        $statements = [
            "CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                email VARCHAR(190) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                role ENUM('admin', 'developer', 'client') NOT NULL DEFAULT 'client',
                avatar_color VARCHAR(20) DEFAULT '#3b82f6',
                is_active TINYINT(1) DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS monitors (
                id INT AUTO_INCREMENT PRIMARY KEY,
                parent_id INT NULL,
                name VARCHAR(150) NOT NULL,
                url VARCHAR(500) NOT NULL,
                type ENUM('website', 'subdomain') NOT NULL DEFAULT 'website',
                status ENUM('up', 'down', 'degraded', 'unknown') DEFAULT 'unknown',
                http_code INT NULL,
                response_time_ms INT NULL,
                ssl_valid TINYINT(1) DEFAULT 0,
                ssl_expiry_date VARCHAR(30) NULL,
                ssl_days_left INT NULL,
                uptime_pct DECIMAL(5,2) DEFAULT 100.00,
                check_interval_min INT DEFAULT 5,
                last_checked_at DATETIME NULL,
                last_error TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_monitors_parent_id (parent_id),
                CONSTRAINT fk_monitors_parent FOREIGN KEY (parent_id) REFERENCES monitors(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS monitor_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                monitor_id INT NOT NULL,
                status VARCHAR(30) NOT NULL,
                http_code INT NULL,
                response_time_ms INT NULL,
                error_message TEXT NULL,
                checked_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_monitor_logs_mid (monitor_id, checked_at),
                CONSTRAINT fk_logs_monitor FOREIGN KEY (monitor_id) REFERENCES monitors(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS email_monitors (
                id INT AUTO_INCREMENT PRIMARY KEY,
                domain VARCHAR(190) NOT NULL,
                mail_host VARCHAR(190) NOT NULL,
                smtp_port INT DEFAULT 587,
                imap_port INT DEFAULT 993,
                pop3_port INT DEFAULT 995,
                status ENUM('healthy', 'warning', 'critical', 'unknown') DEFAULT 'unknown',
                mx_status TINYINT(1) DEFAULT 0,
                mx_records TEXT NULL,
                spf_status TINYINT(1) DEFAULT 0,
                spf_record TEXT NULL,
                dmarc_status TINYINT(1) DEFAULT 0,
                dmarc_record TEXT NULL,
                smtp_open TINYINT(1) DEFAULT 0,
                smtp_latency_ms INT NULL,
                imap_open TINYINT(1) DEFAULT 0,
                pop3_open TINYINT(1) DEFAULT 0,
                deliverability_score INT DEFAULT 0,
                last_checked_at DATETIME NULL,
                notes TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS tickets (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ticket_code VARCHAR(30) NOT NULL UNIQUE,
                title VARCHAR(255) NOT NULL,
                description TEXT NOT NULL,
                category ENUM('bug', 'feature', 'maintenance', 'email_issue', 'downtime') NOT NULL DEFAULT 'bug',
                priority ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'medium',
                status ENUM('open', 'in_progress', 'review', 'resolved', 'closed') NOT NULL DEFAULT 'open',
                related_monitor_id INT NULL,
                related_email_id INT NULL,
                created_by INT NOT NULL,
                assigned_to INT NULL,
                due_date VARCHAR(30) NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_tickets_status (status),
                CONSTRAINT fk_tickets_monitor FOREIGN KEY (related_monitor_id) REFERENCES monitors(id) ON DELETE SET NULL,
                CONSTRAINT fk_tickets_email FOREIGN KEY (related_email_id) REFERENCES email_monitors(id) ON DELETE SET NULL,
                CONSTRAINT fk_tickets_creator FOREIGN KEY (created_by) REFERENCES users(id),
                CONSTRAINT fk_tickets_assignee FOREIGN KEY (assigned_to) REFERENCES users(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS ticket_comments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ticket_id INT NOT NULL,
                user_id INT NOT NULL,
                comment TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_tc_ticket_id (ticket_id),
                CONSTRAINT fk_tc_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
                CONSTRAINT fk_tc_user FOREIGN KEY (user_id) REFERENCES users(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS security_scans (
                id INT AUTO_INCREMENT PRIMARY KEY,
                monitor_id INT NOT NULL UNIQUE,
                overall_status ENUM('secure', 'warning', 'critical') DEFAULT 'secure',
                security_score INT DEFAULT 100,
                malware_status ENUM('clean', 'suspicious', 'infected') DEFAULT 'clean',
                malware_findings TEXT NULL,
                xss_status ENUM('protected', 'partial', 'vulnerable') DEFAULT 'protected',
                xss_headers_score INT DEFAULT 100,
                missing_headers TEXT NULL,
                ddos_status ENUM('normal', 'elevated', 'under_attack') DEFAULT 'normal',
                waf_detected VARCHAR(150) NULL,
                req_per_min INT DEFAULT 0,
                last_scanned_at DATETIME NULL,
                CONSTRAINT fk_sec_monitor FOREIGN KEY (monitor_id) REFERENCES monitors(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS security_events (
                id INT AUTO_INCREMENT PRIMARY KEY,
                monitor_id INT NULL,
                threat_type ENUM('malware', 'ddos', 'xss', 'sqli', 'bruteforce') NOT NULL,
                severity ENUM('low', 'medium', 'high', 'critical') NOT NULL,
                source_ip VARCHAR(100) NULL,
                endpoint VARCHAR(500) NULL,
                payload_summary TEXT NOT NULL,
                action_taken ENUM('blocked', 'quarantined', 'mitigated', 'flagged') DEFAULT 'flagged',
                status ENUM('active', 'mitigated', 'resolved') DEFAULT 'active',
                detected_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_sec_events_type (threat_type, status),
                CONSTRAINT fk_secevt_monitor FOREIGN KEY (monitor_id) REFERENCES monitors(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];

        foreach ($statements as $sql) {
            $pdo->exec($sql);
        }
    }

    private static function migrateSqlite(PDO $pdo): void
    {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                email TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL CHECK(role IN ('admin', 'developer', 'client')),
                avatar_color TEXT DEFAULT '#3b82f6',
                is_active INTEGER DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS monitors (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                parent_id INTEGER NULL REFERENCES monitors(id) ON DELETE CASCADE,
                name TEXT NOT NULL,
                url TEXT NOT NULL,
                type TEXT NOT NULL CHECK(type IN ('website', 'subdomain')),
                status TEXT DEFAULT 'unknown' CHECK(status IN ('up', 'down', 'degraded', 'unknown')),
                http_code INTEGER NULL,
                response_time_ms INTEGER NULL,
                ssl_valid INTEGER DEFAULT 0,
                ssl_expiry_date TEXT NULL,
                ssl_days_left INTEGER NULL,
                uptime_pct REAL DEFAULT 100.0,
                check_interval_min INTEGER DEFAULT 5,
                last_checked_at DATETIME NULL,
                last_error TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS monitor_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                monitor_id INTEGER NOT NULL REFERENCES monitors(id) ON DELETE CASCADE,
                status TEXT NOT NULL,
                http_code INTEGER NULL,
                response_time_ms INTEGER NULL,
                error_message TEXT NULL,
                checked_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS email_monitors (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                domain TEXT NOT NULL,
                mail_host TEXT NOT NULL,
                smtp_port INTEGER DEFAULT 587,
                imap_port INTEGER DEFAULT 993,
                pop3_port INTEGER DEFAULT 995,
                status TEXT DEFAULT 'unknown' CHECK(status IN ('healthy', 'warning', 'critical', 'unknown')),
                mx_status INTEGER DEFAULT 0,
                mx_records TEXT NULL,
                spf_status INTEGER DEFAULT 0,
                spf_record TEXT NULL,
                dmarc_status INTEGER DEFAULT 0,
                dmarc_record TEXT NULL,
                smtp_open INTEGER DEFAULT 0,
                smtp_latency_ms INTEGER NULL,
                imap_open INTEGER DEFAULT 0,
                pop3_open INTEGER DEFAULT 0,
                deliverability_score INTEGER DEFAULT 0,
                last_checked_at DATETIME NULL,
                notes TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS tickets (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ticket_code TEXT UNIQUE NOT NULL,
                title TEXT NOT NULL,
                description TEXT NOT NULL,
                category TEXT NOT NULL CHECK(category IN ('bug', 'feature', 'maintenance', 'email_issue', 'downtime')),
                priority TEXT NOT NULL CHECK(priority IN ('low', 'medium', 'high', 'critical')),
                status TEXT NOT NULL DEFAULT 'open' CHECK(status IN ('open', 'in_progress', 'review', 'resolved', 'closed')),
                related_monitor_id INTEGER NULL REFERENCES monitors(id) ON DELETE SET NULL,
                related_email_id INTEGER NULL REFERENCES email_monitors(id) ON DELETE SET NULL,
                created_by INTEGER NOT NULL REFERENCES users(id),
                assigned_to INTEGER NULL REFERENCES users(id),
                due_date TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS ticket_comments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ticket_id INTEGER NOT NULL REFERENCES tickets(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL REFERENCES users(id),
                comment TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE INDEX IF NOT EXISTS idx_monitor_logs_monitor_id ON monitor_logs(monitor_id, checked_at);
            CREATE INDEX IF NOT EXISTS idx_monitors_parent_id ON monitors(parent_id);
            CREATE INDEX IF NOT EXISTS idx_tickets_status ON tickets(status);
            CREATE INDEX IF NOT EXISTS idx_ticket_comments_ticket_id ON ticket_comments(ticket_id);

            CREATE TABLE IF NOT EXISTS security_scans (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                monitor_id INTEGER UNIQUE NOT NULL REFERENCES monitors(id) ON DELETE CASCADE,
                overall_status TEXT DEFAULT 'secure' CHECK(overall_status IN ('secure', 'warning', 'critical')),
                security_score INTEGER DEFAULT 100,
                malware_status TEXT DEFAULT 'clean' CHECK(malware_status IN ('clean', 'suspicious', 'infected')),
                malware_findings TEXT NULL,
                xss_status TEXT DEFAULT 'protected' CHECK(xss_status IN ('protected', 'partial', 'vulnerable')),
                xss_headers_score INTEGER DEFAULT 100,
                missing_headers TEXT NULL,
                ddos_status TEXT DEFAULT 'normal' CHECK(ddos_status IN ('normal', 'elevated', 'under_attack')),
                waf_detected TEXT NULL,
                req_per_min INTEGER DEFAULT 0,
                last_scanned_at DATETIME NULL
            );

            CREATE TABLE IF NOT EXISTS security_events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                monitor_id INTEGER NULL REFERENCES monitors(id) ON DELETE SET NULL,
                threat_type TEXT NOT NULL CHECK(threat_type IN ('malware', 'ddos', 'xss', 'sqli', 'bruteforce')),
                severity TEXT NOT NULL CHECK(severity IN ('low', 'medium', 'high', 'critical')),
                source_ip TEXT NULL,
                endpoint TEXT NULL,
                payload_summary TEXT NOT NULL,
                action_taken TEXT DEFAULT 'flagged' CHECK(action_taken IN ('blocked', 'quarantined', 'mitigated', 'flagged')),
                status TEXT DEFAULT 'active' CHECK(status IN ('active', 'mitigated', 'resolved')),
                detected_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE INDEX IF NOT EXISTS idx_security_events_type ON security_events(threat_type, status);
        ");
    }

    private static function seedIfEmpty(PDO $pdo): void
    {
        $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($userCount > 0) {
            return;
        }

        // Seed Users (Admin, Developer, Client)
        $stmtUser = $pdo->prepare('INSERT INTO users (name, email, password_hash, role, avatar_color) VALUES (?, ?, ?, ?, ?)');
        $stmtUser->execute(['Alex Morgan (Admin)', 'admin@dash.local', password_hash('admin123', PASSWORD_DEFAULT), 'admin', '#6366f1']);
        $adminId = (int) $pdo->lastInsertId();

        $stmtUser->execute(['Maria Silva (Dev)', 'dev@dash.local', password_hash('dev123', PASSWORD_DEFAULT), 'developer', '#10b981']);
        $devId = (int) $pdo->lastInsertId();

        $stmtUser->execute(['David Costa (Client)', 'client@dash.local', password_hash('client123', PASSWORD_DEFAULT), 'client', '#f59e0b']);
        $clientId = (int) $pdo->lastInsertId();

        // Seed Primary Websites & Subdomains
        $now = date('Y-m-d H:i:s');
        $expOk = date('Y-m-d', strtotime('+84 days'));
        $expSoon = date('Y-m-d', strtotime('+9 days'));
        $expLong = date('Y-m-d', strtotime('+190 days'));

        $stmtMon = $pdo->prepare("
            INSERT INTO monitors (parent_id, name, url, type, status, http_code, response_time_ms, ssl_valid, ssl_expiry_date, ssl_days_left, uptime_pct, check_interval_min, last_checked_at, last_error)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmtMon->execute([null, 'Main Corporate Portal', 'https://salisdev.com', 'website', 'up', 200, 142, 1, $expLong, 190, 99.95, 5, $now, null]);
        $portalId = (int) $pdo->lastInsertId();

        $stmtMon->execute([$portalId, 'API Gateway', 'https://api.salisdev.com', 'subdomain', 'up', 200, 96, 1, $expOk, 84, 99.88, 5, $now, null]);
        $apiId = (int) $pdo->lastInsertId();

        $stmtMon->execute([$portalId, 'Client Dashboard', 'https://app.salisdev.com', 'subdomain', 'degraded', 200, 2340, 1, $expSoon, 9, 98.40, 5, $now, 'Slow response (>2000ms) & SSL expiring soon']);
        $appId = (int) $pdo->lastInsertId();

        $stmtMon->execute([$portalId, 'Staging Server', 'https://staging.salisdev.com', 'subdomain', 'down', 502, 5120, 0, null, null, 91.20, 10, $now, 'HTTP 502 Bad Gateway']);
        $stagingId = (int) $pdo->lastInsertId();

        $stmtMon->execute([null, 'Google Public Check', 'https://www.google.com', 'website', 'up', 200, 118, 1, $expOk, 84, 100.0, 5, $now, null]);
        $googleId = (int) $pdo->lastInsertId();

        $stmtMon->execute([$googleId, 'Docs Subdomain', 'https://docs.salisdev.com', 'subdomain', 'up', 200, 178, 1, $expLong, 190, 99.90, 10, $now, null]);
        $docsId = (int) $pdo->lastInsertId();

        // Seed Monitor Logs
        $stmtLog = $pdo->prepare('INSERT INTO monitor_logs (monitor_id, status, http_code, response_time_ms, error_message, checked_at) VALUES (?, ?, ?, ?, ?, ?)');
        $monitorConfigs = [
            [$portalId, 'up', 200, 135],
            [$apiId, 'up', 200, 95],
            [$appId, 'degraded', 200, 1850],
            [$stagingId, 'down', 502, 4200],
            [$googleId, 'up', 200, 115],
            [$docsId, 'up', 200, 175],
        ];
        foreach ($monitorConfigs as [$mId, $baseStatus, $code, $baseMs]) {
            for ($i = 11; $i >= 0; $i--) {
                $ts = date('Y-m-d H:i:s', strtotime("-{$i} hours"));
                $jitter = random_int(-25, 40);
                $ms = max(40, $baseMs + $jitter);
                $st = ($mId === $stagingId && $i > 3) ? 'up' : $baseStatus;
                $hc = ($st === 'up') ? 200 : $code;
                $err = ($st === 'down') ? 'HTTP 502 Bad Gateway' : null;
                $stmtLog->execute([$mId, $st, $hc, $ms, $err, $ts]);
            }
        }

        // Seed Email Monitors
        $stmtEmail = $pdo->prepare("
            INSERT INTO email_monitors (domain, mail_host, smtp_port, imap_port, pop3_port, status, mx_status, mx_records, spf_status, spf_record, dmarc_status, dmarc_record, smtp_open, smtp_latency_ms, imap_open, pop3_open, deliverability_score, last_checked_at, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmtEmail->execute([
            'gmail.com', 'smtp.gmail.com', 587, 993, 995, 'healthy',
            1, json_encode(['gmail-smtp-in.l.google.com (prio 5)', 'alt1.gmail-smtp-in.l.google.com (prio 10)']),
            1, 'v=spf1 redirect=_spf.google.com',
            1, 'v=DMARC1; p=none; sp=quarantine; rua=mailto:mailauth-reports@google.com',
            1, 84, 1, 1, 100, $now, 'Primary corporate email (Google Workspace)'
        ]);

        $stmtEmail->execute([
            'salisdev.com', 'mail.salisdev.com', 587, 993, 995, 'warning',
            1, json_encode(['mail.salisdev.com (prio 10)']),
            1, 'v=spf1 include:_spf.salisdev.com ~all',
            0, null,
            1, 210, 1, 0, 70, $now, 'DMARC not configured & POP3 port closed'
        ]);

        $stmtEmail->execute([
            'noreply.salisdev.com', 'smtp.noreply.salisdev.com', 587, 993, 995, 'critical',
            0, json_encode([]),
            0, null,
            0, null,
            0, null, 0, 0, 0, $now, 'Transactional SMTP failed to respond on port 587'
        ]);
        $email3Id = (int) $pdo->lastInsertId();

        // Seed Tickets
        $stmtTkt = $pdo->prepare("
            INSERT INTO tickets (ticket_code, title, description, category, priority, status, related_monitor_id, related_email_id, created_by, assigned_to, due_date, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmtTkt->execute([
            'TKT-1001',
            'Fix 502 Bad Gateway on Staging Server',
            'Subdomain staging.salisdev.com has been returning HTTP 502 since 10:00 AM. Likely caused by PHP-FPM worker crash or Nginx upstream restart.',
            'downtime', 'critical', 'in_progress', $stagingId, null, $adminId, $devId, date('Y-m-d', strtotime('+1 day')), $now, $now
        ]);
        $t1 = (int) $pdo->lastInsertId();

        $stmtTkt->execute([
            'TKT-1002',
            'Configure DMARC Record & Fix SMTP for noreply.salisdev.com',
            'Transactional notification emails are landing in spam. Need to add _dmarc TXT record and inspect firewall rules on SMTP port 587.',
            'email_issue', 'high', 'open', null, $email3Id, $clientId, $devId, date('Y-m-d', strtotime('+2 days')), $now, $now
        ]);
        $t2 = (int) $pdo->lastInsertId();

        $stmtTkt->execute([
            'TKT-1003',
            'Add Monthly Uptime PDF Report Export Feature',
            'Client requested a one-click Export PDF button summarizing monthly SLA uptime for websites, subdomains, and email servers.',
            'feature', 'medium', 'open', $portalId, null, $clientId, $devId, date('Y-m-d', strtotime('+7 days')), $now, $now
        ]);

        $stmtTkt->execute([
            'TKT-1004',
            'Renew SSL Certificate on app.salisdev.com & Optimize Queries',
            'SSL certificate for app.salisdev.com expires in 9 days and average response time spikes above 2.3s during peak traffic.',
            'bug', 'high', 'review', $appId, null, $adminId, $devId, date('Y-m-d', strtotime('+3 days')), $now, $now
        ]);

        $stmtTkt->execute([
            'TKT-1005',
            'Add Webhook Alert Integration for Telegram / WhatsApp',
            'Send automated alerts to the DevOps group whenever any website or subdomain remains DOWN for more than 2 consecutive checks.',
            'feature', 'low', 'resolved', $apiId, null, $adminId, $devId, date('Y-m-d', strtotime('-1 day')), $now, $now
        ]);

        // Seed Comments
        $stmtCmt = $pdo->prepare('INSERT INTO ticket_comments (ticket_id, user_id, comment) VALUES (?, ?, ?)');
        $stmtCmt->execute([$t1, $devId, 'Investigating Nginx error logs on the staging server. Found upstream timeout on PHP-FPM workers.']);
        $stmtCmt->execute([$t1, $adminId, 'Please update here once the service restarts and status returns to UP on the dashboard.']);
        $stmtCmt->execute([$t2, $clientId, 'Several users reported not receiving OTP emails since this morning. Please prioritize this issue.']);
    }

    private static function seedSecurityIfEmpty(PDO $pdo): void
    {
        $scanCount = (int) $pdo->query('SELECT COUNT(*) FROM security_scans')->fetchColumn();
        if ($scanCount > 0) {
            return;
        }

        $monitors = $pdo->query('SELECT id, name, url, status FROM monitors ORDER BY id ASC')->fetchAll();
        if (empty($monitors)) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $insertCmd = self::isMysql() ? 'INSERT IGNORE INTO' : 'INSERT OR IGNORE INTO';
        $stmtScan = $pdo->prepare("
            {$insertCmd} security_scans
            (monitor_id, overall_status, security_score, malware_status, malware_findings, xss_status, xss_headers_score, missing_headers, ddos_status, waf_detected, req_per_min, last_scanned_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $portalId = $monitors[0]['id'] ?? null;
        $apiId = $monitors[1]['id'] ?? $portalId;
        $appId = $monitors[2]['id'] ?? $portalId;
        $stagingId = $monitors[3]['id'] ?? $portalId;

        foreach ($monitors as $idx => $m) {
            if ($idx === 0) {
                $stmtScan->execute([$m['id'], 'secure', 94, 'clean', json_encode([]), 'protected', 90, json_encode(['Permissions-Policy']), 'normal', 'Cloudflare WAF', 142, $now]);
            } elseif ($idx === 1) {
                $stmtScan->execute([$m['id'], 'warning', 72, 'clean', json_encode([]), 'protected', 85, json_encode(['Referrer-Policy']), 'elevated', 'Rate-Limit Active', 1840, $now]);
            } elseif ($idx === 2) {
                $stmtScan->execute([$m['id'], 'warning', 65, 'clean', json_encode([]), 'partial', 55, json_encode(['Content-Security-Policy', 'X-Frame-Options']), 'normal', 'Nginx Limit-Req', 310, $now]);
            } elseif ($idx === 3) {
                $stmtScan->execute([$m['id'], 'critical', 34, 'suspicious', json_encode(['Obfuscated eval(atob()) script detected', 'Hidden 0x0 iframe signature']), 'vulnerable', 30, json_encode(['Content-Security-Policy', 'X-Content-Type-Options', 'Strict-Transport-Security', 'X-Frame-Options']), 'under_attack', 'None Detected', 4920, $now]);
            } else {
                $stmtScan->execute([$m['id'], 'secure', 96, 'clean', json_encode([]), 'protected', 95, json_encode([]), 'normal', 'Edge WAF', 85, $now]);
            }
        }

        $stmtEvt = $pdo->prepare("
            INSERT INTO security_events (monitor_id, threat_type, severity, source_ip, endpoint, payload_summary, action_taken, status, detected_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmtEvt->execute([
            $stagingId, 'malware', 'critical', '185.220.101.44', '/assets/js/vendor-cache.js',
            'Obfuscated eval(atob(...)) malware loader & hidden iframe signature detected during live HTML/JS scan.',
            'quarantined', 'active', date('Y-m-d H:i:s', strtotime('-18 minutes'))
        ]);
        $stmtEvt->execute([
            $apiId, 'ddos', 'high', '45.155.205.0/24', '/api/v1/auth/token',
            'HTTP Layer-7 Flood spike detected (4,920 req/min, +380% above baseline). Automated rate-limiting engaged.',
            'mitigated', 'active', date('Y-m-d H:i:s', strtotime('-42 minutes'))
        ]);
        $stmtEvt->execute([
            $appId, 'xss', 'high', '103.142.18.92', '/search?q=%3Cscript%3Ealert(1)%3C/script%3E',
            'Reflected XSS payload attempt (<script> & onerror= handler) blocked; Content-Security-Policy header missing.',
            'blocked', 'active', date('Y-m-d H:i:s', strtotime('-1 hour'))
        ]);
        $stmtEvt->execute([
            $portalId, 'xss', 'medium', '91.134.208.17', '/contact/submit',
            'Stored XSS attempt via SVG onload payload sanitized and blocked by WAF rule #941100.',
            'blocked', 'resolved', date('Y-m-d H:i:s', strtotime('-5 hours'))
        ]);
    }
}
