<?php
declare(strict_types=1);

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/lib/Auth.php';
require_once __DIR__ . '/lib/MonitorEngine.php';
require_once __DIR__ . '/lib/SecurityEngine.php';

try {
    $pdo = Database::getConnection();
} catch (Throwable $e) {
    Auth::jsonError('Failed to connect to database: ' . $e->getMessage(), 500);
}

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$rawInput = file_get_contents('php://input');
$body = $rawInput ? (json_decode($rawInput, true) ?? []) : $_POST;

try {
    switch ($action) {
        // ==================== AUTH ====================
        case 'me':
            Auth::jsonSuccess(['user' => Auth::user($pdo)]);
            break;

        case 'login':
            $email = trim((string) ($body['email'] ?? ''));
            $password = (string) ($body['password'] ?? '');
            if ($email === '' || $password === '') {
                Auth::jsonError('Email and password are required.', 422);
            }
            $user = Auth::login($pdo, $email, $password);
            if (!$user) {
                Auth::jsonError('Invalid email or password.', 401);
            }
            Auth::jsonSuccess(['user' => $user]);
            break;

        case 'logout':
            Auth::logout();
            Auth::jsonSuccess(['message' => 'Signed out successfully.']);
            break;

        // ==================== DASHBOARD OVERVIEW ====================
        case 'dashboard':
            $user = Auth::requireAuth($pdo);

            $monitors = $pdo->query("
                SELECT m.*, p.name AS parent_name
                FROM monitors m
                LEFT JOIN monitors p ON m.parent_id = p.id
                ORDER BY CASE WHEN m.parent_id IS NULL THEN m.id ELSE m.parent_id END ASC, m.type DESC, m.name ASC
            ")->fetchAll();

            $emails = $pdo->query('SELECT * FROM email_monitors ORDER BY id ASC')->fetchAll();
            foreach ($emails as &$em) {
                $em['mx_records_parsed'] = $em['mx_records'] ? (json_decode($em['mx_records'], true) ?: []) : [];
            }
            unset($em);

            $tickets = $pdo->query("
                SELECT t.*,
                       u_cre.name AS creator_name, u_cre.avatar_color AS creator_color,
                       u_ass.name AS assignee_name, u_ass.avatar_color AS assignee_color,
                       m.name AS monitor_name, m.url AS monitor_url,
                       e.domain AS email_domain,
                       (SELECT COUNT(*) FROM ticket_comments tc WHERE tc.ticket_id = t.id) AS comment_count
                FROM tickets t
                LEFT JOIN users u_cre ON t.created_by = u_cre.id
                LEFT JOIN users u_ass ON t.assigned_to = u_ass.id
                LEFT JOIN monitors m ON t.related_monitor_id = m.id
                LEFT JOIN email_monitors e ON t.related_email_id = e.id
                ORDER BY
                    CASE t.priority WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END,
                    t.updated_at DESC
            ")->fetchAll();

            // Chart data: average response time over recent hours (MySQL & SQLite compatible)
            $bucketExpr = Database::isMysql()
                ? "DATE_FORMAT(checked_at, '%Y-%m-%d %H:00')"
                : "substr(checked_at, 1, 13) || ':00'";
            $chartRows = $pdo->query("
                SELECT {$bucketExpr} AS bucket,
                       ROUND(AVG(response_time_ms)) AS avg_ms,
                       SUM(CASE WHEN status = 'up' THEN 1 ELSE 0 END) AS up_count,
                       SUM(CASE WHEN status = 'down' THEN 1 ELSE 0 END) AS down_count
                FROM monitor_logs
                GROUP BY bucket
                ORDER BY bucket DESC
                LIMIT 12
            ")->fetchAll();
            $chartRows = array_reverse($chartRows);

            // Staff list for ticket assignment
            $staff = $pdo->query("SELECT id, name, email, role, avatar_color FROM users WHERE is_active = 1 ORDER BY role ASC, name ASC")->fetchAll();

            // Security Scans (join all monitors so new monitors also appear)
            $securityScans = $pdo->query("
                SELECT m.id AS monitor_id, m.name AS monitor_name, m.url AS monitor_url, m.type AS monitor_type,
                       COALESCE(s.overall_status, 'warning') AS overall_status,
                       COALESCE(s.security_score, 0) AS security_score,
                       COALESCE(s.malware_status, 'clean') AS malware_status,
                       s.malware_findings,
                       COALESCE(s.xss_status, 'partial') AS xss_status,
                       COALESCE(s.xss_headers_score, 0) AS xss_headers_score,
                       s.missing_headers,
                       COALESCE(s.ddos_status, 'normal') AS ddos_status,
                       COALESCE(s.waf_detected, 'Not Scanned') AS waf_detected,
                       COALESCE(s.req_per_min, 0) AS req_per_min,
                       s.last_scanned_at
                FROM monitors m
                LEFT JOIN security_scans s ON s.monitor_id = m.id
                ORDER BY CASE COALESCE(s.overall_status, 'warning') WHEN 'critical' THEN 1 WHEN 'warning' THEN 2 ELSE 3 END, m.id ASC
            ")->fetchAll();
            foreach ($securityScans as &$sc) {
                $sc['malware_findings_parsed'] = $sc['malware_findings'] ? (json_decode($sc['malware_findings'], true) ?: []) : [];
                $sc['missing_headers_parsed'] = $sc['missing_headers'] ? (json_decode($sc['missing_headers'], true) ?: []) : [];
            }
            unset($sc);

            // Security Events (Virus/Malware, DDoS, XSS)
            $securityEvents = $pdo->query("
                SELECT e.*, m.name AS monitor_name, m.url AS monitor_url
                FROM security_events e
                LEFT JOIN monitors m ON e.monitor_id = m.id
                ORDER BY CASE e.status WHEN 'active' THEN 1 WHEN 'mitigated' THEN 2 ELSE 3 END, e.detected_at DESC
                LIMIT 100
            ")->fetchAll();

            $secTotal = count($securityScans);
            $secAvgScore = $secTotal > 0 ? (int) round(array_sum(array_column($securityScans, 'security_score')) / $secTotal) : 100;
            $secMalwareAlerts = count(array_filter($securityScans, fn($s) => in_array($s['malware_status'], ['suspicious', 'infected'], true)));
            $secDdosAlerts = count(array_filter($securityScans, fn($s) => in_array($s['ddos_status'], ['elevated', 'under_attack'], true)));
            $secXssAlerts = count(array_filter($securityScans, fn($s) => in_array($s['xss_status'], ['partial', 'vulnerable'], true)));
            $secActiveEvents = count(array_filter($securityEvents, fn($e) => $e['status'] === 'active'));

            // KPI Summary
            $monTotal = count($monitors);
            $monUp = count(array_filter($monitors, fn($m) => $m['status'] === 'up'));
            $monDegraded = count(array_filter($monitors, fn($m) => $m['status'] === 'degraded'));
            $monDown = count(array_filter($monitors, fn($m) => $m['status'] === 'down'));
            $subTotal = count(array_filter($monitors, fn($m) => $m['type'] === 'subdomain'));
            $webTotal = $monTotal - $subTotal;

            $avgUptime = $monTotal > 0 ? round(array_sum(array_column($monitors, 'uptime_pct')) / $monTotal, 2) : 100.0;
            $validMs = array_filter(array_column($monitors, 'response_time_ms'), fn($v) => $v !== null);
            $avgResponse = count($validMs) > 0 ? (int) round(array_sum($validMs) / count($validMs)) : 0;

            $emailTotal = count($emails);
            $emailHealthy = count(array_filter($emails, fn($e) => $e['status'] === 'healthy'));
            $emailWarning = count(array_filter($emails, fn($e) => $e['status'] === 'warning'));
            $emailCritical = count(array_filter($emails, fn($e) => $e['status'] === 'critical'));

            $tktOpen = count(array_filter($tickets, fn($t) => in_array($t['status'], ['open', 'in_progress', 'review'], true)));
            $tktResolved = count(array_filter($tickets, fn($t) => in_array($t['status'], ['resolved', 'closed'], true)));
            $tktBug = count(array_filter($tickets, fn($t) => in_array($t['category'], ['bug', 'downtime', 'email_issue'], true)));
            $tktFeature = count(array_filter($tickets, fn($t) => $t['category'] === 'feature'));

            Auth::jsonSuccess([
                'user' => $user,
                'summary' => [
                    'monitors_total' => $monTotal,
                    'websites_total' => $webTotal,
                    'subdomains_total' => $subTotal,
                    'monitors_up' => $monUp,
                    'monitors_degraded' => $monDegraded,
                    'monitors_down' => $monDown,
                    'avg_uptime' => $avgUptime,
                    'avg_response_ms' => $avgResponse,
                    'emails_total' => $emailTotal,
                    'emails_healthy' => $emailHealthy,
                    'emails_warning' => $emailWarning,
                    'emails_critical' => $emailCritical,
                    'tickets_total' => count($tickets),
                    'tickets_active' => $tktOpen,
                    'tickets_resolved' => $tktResolved,
                    'tickets_bug' => $tktBug,
                    'tickets_feature' => $tktFeature,
                    'security_avg_score' => $secAvgScore,
                    'security_malware_alerts' => $secMalwareAlerts,
                    'security_ddos_alerts' => $secDdosAlerts,
                    'security_xss_alerts' => $secXssAlerts,
                    'security_active_events' => $secActiveEvents,
                ],
                'monitors' => $monitors,
                'emails' => $emails,
                'tickets' => $tickets,
                'security_scans' => $securityScans,
                'security_events' => $securityEvents,
                'chart' => $chartRows,
                'users' => $staff,
            ]);
            break;

        // ==================== MONITORS (WEBSITE & SUBDOMAIN) ====================
        case 'monitor_save':
            Auth::requireRole($pdo, ['admin', 'developer']);
            $id = !empty($body['id']) ? (int) $body['id'] : null;
            $name = trim((string) ($body['name'] ?? ''));
            $url = trim((string) ($body['url'] ?? ''));
            $type = ($body['type'] ?? 'website') === 'subdomain' ? 'subdomain' : 'website';
            $parentId = ($type === 'subdomain' && !empty($body['parent_id'])) ? (int) $body['parent_id'] : null;
            $interval = max(1, (int) ($body['check_interval_min'] ?? 5));

            if ($name === '' || $url === '') {
                Auth::jsonError('Name and URL are required.', 422);
            }
            if (!preg_match('#^https?://#i', $url)) {
                $url = 'https://' . $url;
            }

            if ($id) {
                $stmt = $pdo->prepare('UPDATE monitors SET parent_id = ?, name = ?, url = ?, type = ?, check_interval_min = ? WHERE id = ?');
                $stmt->execute([$parentId, $name, $url, $type, $interval, $id]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO monitors (parent_id, name, url, type, check_interval_min) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$parentId, $name, $url, $type, $interval]);
                $id = (int) $pdo->lastInsertId();
            }

            $stmtGet = $pdo->prepare('SELECT * FROM monitors WHERE id = ?');
            $stmtGet->execute([$id]);
            $monitor = $stmtGet->fetch();

            if (!empty($body['check_now'])) {
                $monitor = MonitorEngine::checkWebsite($pdo, $monitor);
            }

            Auth::jsonSuccess(['monitor' => $monitor]);
            break;

        case 'monitor_delete':
            Auth::requireRole($pdo, ['admin']);
            $id = (int) ($body['id'] ?? $_GET['id'] ?? 0);
            if ($id <= 0) {
                Auth::jsonError('Invalid monitor ID.', 422);
            }
            $stmt = $pdo->prepare('DELETE FROM monitors WHERE id = ?');
            $stmt->execute([$id]);
            Auth::jsonSuccess(['deleted' => $id]);
            break;

        case 'monitor_check':
            Auth::requireRole($pdo, ['admin', 'developer']);
            $id = (int) ($body['id'] ?? $_GET['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM monitors WHERE id = ?');
            $stmt->execute([$id]);
            $monitor = $stmt->fetch();
            if (!$monitor) {
                Auth::jsonError('Monitor not found.', 404);
            }
            $updated = MonitorEngine::checkWebsite($pdo, $monitor);
            Auth::jsonSuccess(['monitor' => $updated]);
            break;

        case 'monitors_check_all':
            Auth::requireRole($pdo, ['admin', 'developer']);
            $rows = $pdo->query('SELECT * FROM monitors ORDER BY id ASC')->fetchAll();
            $results = [];
            foreach ($rows as $row) {
                $results[] = MonitorEngine::checkWebsite($pdo, $row);
            }
            Auth::jsonSuccess(['monitors' => $results, 'checked' => count($results)]);
            break;

        case 'monitor_logs':
            Auth::requireAuth($pdo);
            $id = (int) ($_GET['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM monitor_logs WHERE monitor_id = ? ORDER BY id DESC LIMIT 30');
            $stmt->execute([$id]);
            Auth::jsonSuccess(['logs' => $stmt->fetchAll()]);
            break;

        // ==================== EMAIL MONITORS ====================
        case 'email_save':
            Auth::requireRole($pdo, ['admin', 'developer']);
            $id = !empty($body['id']) ? (int) $body['id'] : null;
            $domain = trim((string) ($body['domain'] ?? ''));
            $emailAddress = trim((string) ($body['email_address'] ?? ''));
            $webmailUrl = trim((string) ($body['webmail_url'] ?? ''));
            $mailHost = trim((string) ($body['mail_host'] ?? ''));
            $smtpPort = (int) ($body['smtp_port'] ?? 465);
            $imapPort = (int) ($body['imap_port'] ?? 993);
            $pop3Port = (int) ($body['pop3_port'] ?? 995);
            $notes = trim((string) ($body['notes'] ?? ''));

            if ($domain === '' && str_contains($emailAddress, '@')) {
                $domain = substr(strrchr($emailAddress, '@'), 1);
            }
            if ($domain === '' || $mailHost === '') {
                Auth::jsonError('Domain and Mail Host are required.', 422);
            }

            if ($id) {
                $stmt = $pdo->prepare('UPDATE email_monitors SET domain = ?, email_address = ?, webmail_url = ?, mail_host = ?, smtp_port = ?, imap_port = ?, pop3_port = ?, notes = ? WHERE id = ?');
                $stmt->execute([$domain, $emailAddress ?: null, $webmailUrl ?: null, $mailHost, $smtpPort, $imapPort, $pop3Port, $notes, $id]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO email_monitors (domain, email_address, webmail_url, mail_host, smtp_port, imap_port, pop3_port, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$domain, $emailAddress ?: null, $webmailUrl ?: null, $mailHost, $smtpPort, $imapPort, $pop3Port, $notes]);
                $id = (int) $pdo->lastInsertId();
            }

            $stmtGet = $pdo->prepare('SELECT * FROM email_monitors WHERE id = ?');
            $stmtGet->execute([$id]);
            $emailMon = $stmtGet->fetch();

            if (!empty($body['check_now'])) {
                $emailMon = MonitorEngine::checkEmail($pdo, $emailMon);
            }

            Auth::jsonSuccess(['email' => $emailMon]);
            break;

        case 'email_delete':
            Auth::requireRole($pdo, ['admin']);
            $id = (int) ($body['id'] ?? $_GET['id'] ?? 0);
            if ($id <= 0) {
                Auth::jsonError('Invalid email monitor ID.', 422);
            }
            $pdo->prepare('DELETE FROM email_monitors WHERE id = ?')->execute([$id]);
            Auth::jsonSuccess(['deleted' => $id]);
            break;

        case 'email_check':
            Auth::requireRole($pdo, ['admin', 'developer']);
            $id = (int) ($body['id'] ?? $_GET['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM email_monitors WHERE id = ?');
            $stmt->execute([$id]);
            $emailMon = $stmt->fetch();
            if (!$emailMon) {
                Auth::jsonError('Email monitor not found.', 404);
            }
            $updated = MonitorEngine::checkEmail($pdo, $emailMon);
            Auth::jsonSuccess(['email' => $updated]);
            break;

        case 'emails_check_all':
            Auth::requireRole($pdo, ['admin', 'developer']);
            $rows = $pdo->query('SELECT * FROM email_monitors ORDER BY id ASC')->fetchAll();
            $results = [];
            foreach ($rows as $row) {
                $results[] = MonitorEngine::checkEmail($pdo, $row);
            }
            Auth::jsonSuccess(['emails' => $results, 'checked' => count($results)]);
            break;

        // ==================== TICKETING ====================
        case 'ticket_save':
            $user = Auth::requireAuth($pdo);
            $id = !empty($body['id']) ? (int) $body['id'] : null;
            $title = trim((string) ($body['title'] ?? ''));
            $description = trim((string) ($body['description'] ?? ''));
            $category = (string) ($body['category'] ?? 'bug');
            $priority = (string) ($body['priority'] ?? 'medium');
            $status = (string) ($body['status'] ?? 'open');
            $relatedMonitorId = !empty($body['related_monitor_id']) ? (int) $body['related_monitor_id'] : null;
            $relatedEmailId = !empty($body['related_email_id']) ? (int) $body['related_email_id'] : null;
            $assignedTo = !empty($body['assigned_to']) ? (int) $body['assigned_to'] : null;
            $dueDate = !empty($body['due_date']) ? trim((string) $body['due_date']) : null;

            $validCats = ['bug', 'feature', 'maintenance', 'email_issue', 'downtime'];
            $validPrios = ['low', 'medium', 'high', 'critical'];
            $validStats = ['open', 'in_progress', 'review', 'resolved', 'closed'];

            if ($title === '' || $description === '') {
                Auth::jsonError('Ticket title and description are required.', 422);
            }
            if (!in_array($category, $validCats, true)) {
                $category = 'bug';
            }
            if (!in_array($priority, $validPrios, true)) {
                $priority = 'medium';
            }
            if (!in_array($status, $validStats, true)) {
                $status = 'open';
            }

            $now = date('Y-m-d H:i:s');

            if ($id) {
                // Only admin/developer or ticket creator can edit
                $existing = $pdo->prepare('SELECT * FROM tickets WHERE id = ?');
                $existing->execute([$id]);
                $old = $existing->fetch();
                if (!$old) {
                    Auth::jsonError('Ticket not found.', 404);
                }
                if ($user['role'] === 'client' && (int) $old['created_by'] !== (int) $user['id']) {
                    Auth::jsonError('You can only edit tickets you created.', 403);
                }
                if ($user['role'] === 'client') {
                    // Clients cannot force-change status/assignee on edit
                    $status = $old['status'];
                    $assignedTo = $old['assigned_to'];
                }

                $stmt = $pdo->prepare("
                    UPDATE tickets
                    SET title = ?, description = ?, category = ?, priority = ?, status = ?,
                        related_monitor_id = ?, related_email_id = ?, assigned_to = ?, due_date = ?, updated_at = ?
                    WHERE id = ?
                ");
                $stmt->execute([$title, $description, $category, $priority, $status, $relatedMonitorId, $relatedEmailId, $assignedTo, $dueDate, $now, $id]);
            } else {
                // Generate unique ticket code
                $maxId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM tickets')->fetchColumn();
                $code = 'TKT-' . (1001 + $maxId);
                if ($user['role'] === 'client') {
                    $status = 'open';
                }
                $stmt = $pdo->prepare("
                    INSERT INTO tickets (ticket_code, title, description, category, priority, status, related_monitor_id, related_email_id, created_by, assigned_to, due_date, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$code, $title, $description, $category, $priority, $status, $relatedMonitorId, $relatedEmailId, $user['id'], $assignedTo, $dueDate, $now, $now]);
                $id = (int) $pdo->lastInsertId();
            }

            Auth::jsonSuccess(['id' => $id]);
            break;

        case 'ticket_status':
            Auth::requireRole($pdo, ['admin', 'developer']);
            $id = (int) ($body['id'] ?? 0);
            $status = (string) ($body['status'] ?? '');
            $validStats = ['open', 'in_progress', 'review', 'resolved', 'closed'];
            if ($id <= 0 || !in_array($status, $validStats, true)) {
                Auth::jsonError('Invalid ticket status.', 422);
            }
            $stmt = $pdo->prepare('UPDATE tickets SET status = ?, updated_at = ? WHERE id = ?');
            $stmt->execute([$status, date('Y-m-d H:i:s'), $id]);
            Auth::jsonSuccess(['id' => $id, 'status' => $status]);
            break;

        case 'ticket_delete':
            Auth::requireRole($pdo, ['admin']);
            $id = (int) ($body['id'] ?? $_GET['id'] ?? 0);
            if ($id <= 0) {
                Auth::jsonError('Invalid ticket ID.', 422);
            }
            $pdo->prepare('DELETE FROM tickets WHERE id = ?')->execute([$id]);
            Auth::jsonSuccess(['deleted' => $id]);
            break;

        case 'ticket_detail':
            Auth::requireAuth($pdo);
            $id = (int) ($_GET['id'] ?? 0);
            $stmt = $pdo->prepare("
                SELECT t.*,
                       u_cre.name AS creator_name, u_cre.role AS creator_role, u_cre.avatar_color AS creator_color,
                       u_ass.name AS assignee_name, u_ass.avatar_color AS assignee_color,
                       m.name AS monitor_name, m.url AS monitor_url,
                       e.domain AS email_domain
                FROM tickets t
                LEFT JOIN users u_cre ON t.created_by = u_cre.id
                LEFT JOIN users u_ass ON t.assigned_to = u_ass.id
                LEFT JOIN monitors m ON t.related_monitor_id = m.id
                LEFT JOIN email_monitors e ON t.related_email_id = e.id
                WHERE t.id = ?
            ");
            $stmt->execute([$id]);
            $ticket = $stmt->fetch();
            if (!$ticket) {
                Auth::jsonError('Tiket tidak ditemukan.', 404);
            }

            $stmtC = $pdo->prepare("
                SELECT tc.*, u.name AS user_name, u.role AS user_role, u.avatar_color AS user_color
                FROM ticket_comments tc
                JOIN users u ON tc.user_id = u.id
                WHERE tc.ticket_id = ?
                ORDER BY tc.created_at ASC
            ");
            $stmtC->execute([$id]);
            $comments = $stmtC->fetchAll();

            Auth::jsonSuccess(['ticket' => $ticket, 'comments' => $comments]);
            break;

        case 'ticket_comment':
            $user = Auth::requireAuth($pdo);
            $ticketId = (int) ($body['ticket_id'] ?? 0);
            $comment = trim((string) ($body['comment'] ?? ''));
            if ($ticketId <= 0 || $comment === '') {
                Auth::jsonError('Comment cannot be empty.', 422);
            }
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare('INSERT INTO ticket_comments (ticket_id, user_id, comment, created_at) VALUES (?, ?, ?, ?)');
            $stmt->execute([$ticketId, $user['id'], $comment, $now]);
            $pdo->prepare('UPDATE tickets SET updated_at = ? WHERE id = ?')->execute([$now, $ticketId]);
            Auth::jsonSuccess(['id' => (int) $pdo->lastInsertId()]);
            break;

        // ==================== SECURITY MONITORING (VIRUS / DDOS / XSS) ====================
        case 'security_scan':
            Auth::requireRole($pdo, ['admin', 'developer']);
            $monitorId = (int) ($body['monitor_id'] ?? $_GET['monitor_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM monitors WHERE id = ?');
            $stmt->execute([$monitorId]);
            $monitor = $stmt->fetch();
            if (!$monitor) {
                Auth::jsonError('Monitor not found.', 404);
            }
            $scan = SecurityEngine::scanMonitor($pdo, $monitor);
            Auth::jsonSuccess(['scan' => $scan]);
            break;

        case 'security_scan_all':
            Auth::requireRole($pdo, ['admin', 'developer']);
            $rows = $pdo->query('SELECT * FROM monitors ORDER BY id ASC')->fetchAll();
            $results = [];
            foreach ($rows as $row) {
                $results[] = SecurityEngine::scanMonitor($pdo, $row);
            }
            Auth::jsonSuccess(['scans' => $results, 'scanned' => count($results)]);
            break;

        case 'security_event_save':
            Auth::requireRole($pdo, ['admin', 'developer']);
            $monitorId = !empty($body['monitor_id']) ? (int) $body['monitor_id'] : null;
            $threatType = (string) ($body['threat_type'] ?? 'xss');
            $severity = (string) ($body['severity'] ?? 'high');
            $sourceIp = trim((string) ($body['source_ip'] ?? ''));
            $endpoint = trim((string) ($body['endpoint'] ?? '/'));
            $payload = trim((string) ($body['payload_summary'] ?? ''));
            $actionTaken = (string) ($body['action_taken'] ?? 'blocked');

            if ($payload === '') {
                Auth::jsonError('Threat summary / payload description is required.', 422);
            }
            if (!in_array($threatType, ['malware', 'ddos', 'xss', 'sqli', 'bruteforce'], true)) {
                $threatType = 'xss';
            }
            if (!in_array($severity, ['low', 'medium', 'high', 'critical'], true)) {
                $severity = 'high';
            }
            if (!in_array($actionTaken, ['blocked', 'quarantined', 'mitigated', 'flagged'], true)) {
                $actionTaken = 'flagged';
            }

            $stmt = $pdo->prepare("
                INSERT INTO security_events (monitor_id, threat_type, severity, source_ip, endpoint, payload_summary, action_taken, status, detected_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'active', ?)
            ");
            $stmt->execute([$monitorId, $threatType, $severity, $sourceIp ?: 'Unknown', $endpoint ?: '/', $payload, $actionTaken, date('Y-m-d H:i:s')]);
            Auth::jsonSuccess(['id' => (int) $pdo->lastInsertId()]);
            break;

        case 'security_event_status':
            Auth::requireRole($pdo, ['admin', 'developer']);
            $id = (int) ($body['id'] ?? 0);
            $status = (string) ($body['status'] ?? '');
            if ($id <= 0 || !in_array($status, ['active', 'mitigated', 'resolved'], true)) {
                Auth::jsonError('Invalid security event status.', 422);
            }
            $pdo->prepare('UPDATE security_events SET status = ? WHERE id = ?')->execute([$status, $id]);
            Auth::jsonSuccess(['id' => $id, 'status' => $status]);
            break;

        case 'security_event_delete':
            Auth::requireRole($pdo, ['admin']);
            $id = (int) ($body['id'] ?? $_GET['id'] ?? 0);
            if ($id <= 0) {
                Auth::jsonError('Invalid security event ID.', 422);
            }
            $pdo->prepare('DELETE FROM security_events WHERE id = ?')->execute([$id]);
            Auth::jsonSuccess(['deleted' => $id]);
            break;

        // ==================== USER MANAGEMENT (ADMIN ONLY) ====================
        case 'user_save':
            Auth::requireRole($pdo, ['admin']);
            $id = !empty($body['id']) ? (int) $body['id'] : null;
            $name = trim((string) ($body['name'] ?? ''));
            $email = trim((string) ($body['email'] ?? ''));
            $role = (string) ($body['role'] ?? 'client');
            $password = (string) ($body['password'] ?? '');
            $color = trim((string) ($body['avatar_color'] ?? '#3b82f6'));

            if ($name === '' || $email === '') {
                Auth::jsonError('User name and email are required.', 422);
            }
            if (!in_array($role, ['admin', 'developer', 'client'], true)) {
                $role = 'client';
            }

            if ($id) {
                if ($password !== '') {
                    $stmt = $pdo->prepare('UPDATE users SET name = ?, email = ?, role = ?, password_hash = ?, avatar_color = ? WHERE id = ?');
                    $stmt->execute([$name, $email, $role, password_hash($password, PASSWORD_DEFAULT), $color, $id]);
                } else {
                    $stmt = $pdo->prepare('UPDATE users SET name = ?, email = ?, role = ?, avatar_color = ? WHERE id = ?');
                    $stmt->execute([$name, $email, $role, $color, $id]);
                }
            } else {
                if (strlen($password) < 6) {
                    Auth::jsonError('Password must be at least 6 characters for new users.', 422);
                }
                $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role, avatar_color) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $color]);
                $id = (int) $pdo->lastInsertId();
            }

            Auth::jsonSuccess(['id' => $id]);
            break;

        case 'user_delete':
            $me = Auth::requireRole($pdo, ['admin']);
            $id = (int) ($body['id'] ?? $_GET['id'] ?? 0);
            if ($id <= 0 || $id === (int) $me['id']) {
                Auth::jsonError('You cannot deactivate your own account.', 422);
            }
            $pdo->prepare('UPDATE users SET is_active = 0 WHERE id = ?')->execute([$id]);
            Auth::jsonSuccess(['deactivated' => $id]);
            break;

        default:
            Auth::jsonError('API endpoint not found.', 404);
    }
} catch (PDOException $e) {
    if (str_contains($e->getMessage(), 'UNIQUE')) {
        Auth::jsonError('Duplicate entry detected (email or unique code already exists).', 409);
    }
    Auth::jsonError('Database error: ' . $e->getMessage(), 500);
} catch (Throwable $e) {
    Auth::jsonError('Server error: ' . $e->getMessage(), 500);
}
