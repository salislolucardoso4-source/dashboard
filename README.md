# Salis Monitoring — Unified Website, Subdomain, Email, Security & Ticketing Dashboard

A lightweight, self-hosted monitoring and ticketing dashboard built with **PHP 8 + SQLite + Tailwind CSS + Alpine.js + Chart.js**. Designed to run out-of-the-box on Laragon, XAMPP, or any PHP 8 web server without build steps.

## Key Features
- **Website & Subdomain Monitoring**: Live HTTP/HTTPS status checks, response latency tracking (ms), SSL certificate expiration checks, uptime percentage calculation, and check history logs.
- **Email Server Monitoring**: Live DNS inspection (**MX, SPF, DMARC**), **SMTP / IMAP / POP3** port connectivity & latency probing, and Deliverability Score (0–100).
- **Security & Threat Monitoring**: Live **Virus/Malware** heuristic scanning, **DDoS / WAF** traffic anomaly detection, **XSS & Security Headers** audit (`CSP`, `HSTS`, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`), and a Threat/Attack event log.
- **Ticketing System (Bug Fixes & Feature Requests)**: Kanban Board & List views, categories (`Bug Fix`, `Feature Request`, `Downtime`, `Email Issue`, `Maintenance`), priorities, PIC assignment, comments, and 1-click ticket creation from any monitor/email/security alert.
- **Multi-Role Authentication (RBAC)**: Administrator, Developer/Technician, and User/Client roles.
- **4-Language Interface**: English (default), Tetum, Português, and Bahasa Indonesia with flag dropdown selector.
- **WhatsApp Support Integration**: Quick sidebar support link and 1-click ticket sharing via WhatsApp.

## Quick Start (Laragon / PHP 8)
1. Clone this repository into your web root (e.g. `c:\laragon\www\dash`).
2. Ensure PHP 8+ extensions `pdo_sqlite`, `curl`, `openssl`, and `gd` are enabled.
3. Open `http://dash.test` or `http://localhost/dash` (or run `php -S 127.0.0.1:8000`).
4. SQLite database (`data/monitor.sqlite`) is automatically created and seeded on first load.

### Default Demo Accounts
| Role | Email | Password |
| :--- | :--- | :--- |
| Administrator | `admin@dash.local` | `admin123` |
| Developer | `dev@dash.local` | `dev123` |
| Client | `client@dash.local` | `client123` |
