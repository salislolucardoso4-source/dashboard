<?php
declare(strict_types=1);

class MonitorEngine
{
    /**
     * Check a Website or Subdomain via cURL + OpenSSL certificate inspection.
     */
    public static function checkWebsite(PDO $pdo, array $monitor): array
    {
        $url = trim($monitor['url']);
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }

        $start = microtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT => 'SalisMonitoring/1.0 (+PHP8)',
            CURLOPT_NOBODY => false,
        ]);

        curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        $responseMs = (int) round((microtime(true) - $start) * 1000);

        // SSL check if HTTPS
        $sslValid = 0;
        $sslExpiryDate = null;
        $sslDaysLeft = null;
        $parsed = parse_url($url);
        $host = $parsed['host'] ?? '';
        $scheme = strtolower($parsed['scheme'] ?? 'http');

        if ($scheme === 'https' && $host !== '') {
            $sslInfo = self::inspectSsl($host, (int) ($parsed['port'] ?? 443));
            $sslValid = $sslInfo['valid'] ? 1 : 0;
            $sslExpiryDate = $sslInfo['expiry_date'];
            $sslDaysLeft = $sslInfo['days_left'];
        }

        // Determine status
        $errorMsg = null;
        if ($curlErr !== '' || $httpCode === 0) {
            $status = 'down';
            $errorMsg = $curlErr !== '' ? $curlErr : 'No HTTP response received';
        } elseif ($httpCode >= 400) {
            $status = 'down';
            $errorMsg = "HTTP {$httpCode}";
        } elseif ($responseMs >= 2000 || ($sslDaysLeft !== null && $sslDaysLeft < 14)) {
            $status = 'degraded';
            $reasons = [];
            if ($responseMs >= 2000) {
                $reasons[] = "Slow response ({$responseMs}ms)";
            }
            if ($sslDaysLeft !== null && $sslDaysLeft < 14) {
                $reasons[] = "SSL expires in {$sslDaysLeft} days";
            }
            $errorMsg = implode(' & ', $reasons);
        } else {
            $status = 'up';
        }

        $now = date('Y-m-d H:i:s');

        // Insert into monitor_logs
        $stmtLog = $pdo->prepare('INSERT INTO monitor_logs (monitor_id, status, http_code, response_time_ms, error_message, checked_at) VALUES (?, ?, ?, ?, ?, ?)');
        $stmtLog->execute([$monitor['id'], $status, $httpCode ?: null, $responseMs, $errorMsg, $now]);

        // Recalculate uptime from last 50 checks
        $stmtUp = $pdo->prepare("
            SELECT COUNT(*) as total,
                   SUM(CASE WHEN status IN ('up', 'degraded') THEN 1 ELSE 0 END) as healthy
            FROM (SELECT status FROM monitor_logs WHERE monitor_id = ? ORDER BY id DESC LIMIT 50)
        ");
        $stmtUp->execute([$monitor['id']]);
        $upRow = $stmtUp->fetch();
        $uptimePct = ($upRow && (int) $upRow['total'] > 0)
            ? round(((int) $upRow['healthy'] / (int) $upRow['total']) * 100, 2)
            : 100.0;

        // Update monitor row
        $stmtUpdate = $pdo->prepare("
            UPDATE monitors
            SET status = ?, http_code = ?, response_time_ms = ?, ssl_valid = ?, ssl_expiry_date = ?, ssl_days_left = ?,
                uptime_pct = ?, last_checked_at = ?, last_error = ?
            WHERE id = ?
        ");
        $stmtUpdate->execute([
            $status,
            $httpCode ?: null,
            $responseMs,
            $sslValid,
            $sslExpiryDate,
            $sslDaysLeft,
            $uptimePct,
            $now,
            $errorMsg,
            $monitor['id'],
        ]);

        $stmtGet = $pdo->prepare('SELECT * FROM monitors WHERE id = ?');
        $stmtGet->execute([$monitor['id']]);
        return $stmtGet->fetch();
    }

    private static function inspectSsl(string $host, int $port = 443): array
    {
        $result = ['valid' => false, 'expiry_date' => null, 'days_left' => null];
        $ctx = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'verify_peer' => false,
                'verify_peer_name' => false,
                'SNI_enabled' => true,
                'peer_name' => $host,
            ],
        ]);
        $client = @stream_socket_client("ssl://{$host}:{$port}", $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $ctx);
        if (!$client) {
            return $result;
        }
        $params = stream_context_get_params($client);
        fclose($client);

        if (empty($params['options']['ssl']['peer_certificate'])) {
            return $result;
        }
        $cert = openssl_x509_parse($params['options']['ssl']['peer_certificate']);
        if (!$cert || empty($cert['validTo_time_t'])) {
            return $result;
        }
        $validTo = (int) $cert['validTo_time_t'];
        $daysLeft = (int) floor(($validTo - time()) / 86400);
        return [
            'valid' => $daysLeft > 0,
            'expiry_date' => date('Y-m-d', $validTo),
            'days_left' => $daysLeft,
        ];
    }

    /**
     * Check Email Server DNS (MX, SPF, DMARC) + TCP ports (SMTP, IMAP, POP3).
     */
    public static function checkEmail(PDO $pdo, array $emailMonitor): array
    {
        $domain = trim($emailMonitor['domain']);
        $mailHost = trim($emailMonitor['mail_host']);
        $smtpPort = (int) ($emailMonitor['smtp_port'] ?: 587);
        $imapPort = (int) ($emailMonitor['imap_port'] ?: 993);
        $pop3Port = (int) ($emailMonitor['pop3_port'] ?: 995);

        // 1. MX Records
        $mxList = [];
        $mxRaw = @dns_get_record($domain, DNS_MX);
        if (is_array($mxRaw) && count($mxRaw) > 0) {
            usort($mxRaw, fn($a, $b) => ($a['pri'] ?? 0) <=> ($b['pri'] ?? 0));
            foreach ($mxRaw as $rec) {
                $mxList[] = ($rec['target'] ?? '') . ' (prio ' . ($rec['pri'] ?? 0) . ')';
            }
        }
        $mxStatus = count($mxList) > 0 ? 1 : 0;

        // 2. SPF Record (TXT on domain)
        $spfRecord = null;
        $txtRaw = @dns_get_record($domain, DNS_TXT);
        if (is_array($txtRaw)) {
            foreach ($txtRaw as $rec) {
                $txt = $rec['txt'] ?? '';
                if (stripos($txt, 'v=spf1') === 0) {
                    $spfRecord = $txt;
                    break;
                }
            }
        }
        $spfStatus = $spfRecord !== null ? 1 : 0;

        // 3. DMARC Record (TXT on _dmarc.domain)
        $dmarcRecord = null;
        $dmarcRaw = @dns_get_record('_dmarc.' . $domain, DNS_TXT);
        if (is_array($dmarcRaw)) {
            foreach ($dmarcRaw as $rec) {
                $txt = $rec['txt'] ?? '';
                if (stripos($txt, 'v=DMARC1') === 0) {
                    $dmarcRecord = $txt;
                    break;
                }
            }
        }
        $dmarcStatus = $dmarcRecord !== null ? 1 : 0;

        // 4. Port checks (SMTP, IMAP, POP3)
        [$smtpOpen, $smtpLatency] = self::probePort($mailHost, $smtpPort, 4);
        [$imapOpen] = self::probePort($mailHost, $imapPort, 3);
        [$pop3Open] = self::probePort($mailHost, $pop3Port, 3);

        // 5. Webmail HTTP/HTTPS check (optional)
        $webmailUrl = trim((string) ($emailMonitor['webmail_url'] ?? ''));
        $webmailStatus = 'unknown';
        $webmailHttpCode = null;
        $webmailLatency = null;
        if ($webmailUrl !== '') {
            [$webmailStatus, $webmailHttpCode, $webmailLatency] = self::probeWebmail($webmailUrl);
        }

        // Deliverability score (0-100)
        $score = 0;
        if ($mxStatus) {
            $score += 25;
        }
        if ($spfStatus) {
            $score += 25;
        }
        if ($dmarcStatus) {
            $score += 20;
        }
        if ($smtpOpen) {
            $score += 20;
        }
        if ($imapOpen || $pop3Open) {
            $score += 10;
        }

        if ($score >= 80 && $mxStatus && $smtpOpen && ($webmailUrl === '' || $webmailStatus === 'up')) {
            $status = 'healthy';
        } elseif ($score >= 45 && ($mxStatus || $smtpOpen || $webmailStatus === 'up')) {
            $status = 'warning';
        } else {
            $status = 'critical';
        }

        $now = date('Y-m-d H:i:s');
        $stmt = $pdo->prepare("
            UPDATE email_monitors
            SET status = ?, mx_status = ?, mx_records = ?, spf_status = ?, spf_record = ?,
                dmarc_status = ?, dmarc_record = ?, smtp_open = ?, smtp_latency_ms = ?,
                imap_open = ?, pop3_open = ?, deliverability_score = ?,
                webmail_status = ?, webmail_http_code = ?, webmail_latency_ms = ?,
                last_checked_at = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $status,
            $mxStatus,
            json_encode($mxList, JSON_UNESCAPED_UNICODE),
            $spfStatus,
            $spfRecord,
            $dmarcStatus,
            $dmarcRecord,
            $smtpOpen ? 1 : 0,
            $smtpLatency,
            $imapOpen ? 1 : 0,
            $pop3Open ? 1 : 0,
            $score,
            $webmailStatus,
            $webmailHttpCode,
            $webmailLatency,
            $now,
            $emailMonitor['id'],
        ]);

        $stmtGet = $pdo->prepare('SELECT * FROM email_monitors WHERE id = ?');
        $stmtGet->execute([$emailMonitor['id']]);
        return $stmtGet->fetch();
    }

    private static function probePort(string $host, int $port, int $timeout = 3): array
    {
        if ($host === '' || $port <= 0) {
            return [false, null];
        }
        $start = microtime(true);
        $fp = @fsockopen($host, $port, $errno, $errstr, $timeout);
        if ($fp) {
            $ms = (int) round((microtime(true) - $start) * 1000);
            fclose($fp);
            return [true, $ms];
        }
        return [false, null];
    }

    private static function probeWebmail(string $url): array
    {
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        $start = microtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT => 'SalisMonitoring-Webmail/1.0 (+PHP8)',
            CURLOPT_NOBODY => true,
        ]);
        curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $ms = (int) round((microtime(true) - $start) * 1000);

        // cPanel Webmail (:2096) returns 200 or 401/302 when reachable and healthy
        if ($err === '' && $httpCode > 0 && $httpCode < 500) {
            return ['up', $httpCode, $ms];
        }
        return ['down', $httpCode ?: null, $ms];
    }
}
