function dashboardApp() {
    return {
        // Language state (default: English)
        whatsappNumber: '67078743386',
        whatsappDisplay: '+670 7874 3386',
        lang: 'en',
        langMenuOpen: false,
        supportedLangs: [
            {
                code: 'en',
                label: 'EN',
                name: 'English',
                flagSvg: '<svg class="w-5 h-3.5 rounded-[2px] shrink-0 shadow-sm overflow-hidden" viewBox="0 0 60 36"><rect width="60" height="36" fill="#012169"/><path d="M0 0L60 36M60 0L0 36" stroke="#fff" stroke-width="6"/><path d="M0 0L60 36M60 0L0 36" stroke="#C8102E" stroke-width="2.5"/><path d="M30 0V36M0 18H60" stroke="#fff" stroke-width="10"/><path d="M30 0V36M0 18H60" stroke="#C8102E" stroke-width="6"/></svg>'
            },
            {
                code: 'tet',
                label: 'TET',
                name: 'Tetum',
                flagSvg: '<svg class="w-5 h-3.5 rounded-[2px] shrink-0 shadow-sm" viewBox="0 0 60 36"><rect width="60" height="36" fill="#DC241F"/><polygon points="0,0 30,18 0,36" fill="#FFC726"/><polygon points="0,0 20,18 0,36" fill="#000000"/><polygon points="7.5,12.5 8.9,16.5 13,16.5 9.7,18.9 10.9,22.8 7.5,20.4 4.1,22.8 5.3,18.9 2,16.5 6.1,16.5" fill="#FFFFFF"/></svg>'
            },
            {
                code: 'pt',
                label: 'PT',
                name: 'Português',
                flagSvg: '<svg class="w-5 h-3.5 rounded-[2px] shrink-0 shadow-sm" viewBox="0 0 60 36"><rect width="24" height="36" fill="#006600"/><rect x="24" width="36" height="36" fill="#FF0000"/><circle cx="24" cy="18" r="6.5" fill="#FFCC00" stroke="#006600" stroke-width="0.8"/><rect x="21.5" y="15" width="5" height="6" rx="1" fill="#FFFFFF" stroke="#FF0000" stroke-width="1"/></svg>'
            },
            {
                code: 'id',
                label: 'ID',
                name: 'Indonesia',
                flagSvg: '<svg class="w-5 h-3.5 rounded-[2px] shrink-0 shadow-sm" viewBox="0 0 60 36"><rect width="60" height="18" fill="#CE1126"/><rect y="18" width="60" height="18" fill="#FFFFFF"/></svg>'
            },
        ],

        get currentLang() {
            return this.supportedLangs.find(l => l.code === this.lang) || this.supportedLangs[0];
        },

        // Auth state
        loadingAuth: true,
        user: null,
        loginForm: { email: '', password: '' },
        loginError: '',
        loginBusy: false,

        // Navigation & UI state
        activeTab: 'overview',
        mobileMenuOpen: false,
        loadingData: false,
        checkingIds: {},
        checkingAllMonitors: false,
        checkingAllEmails: false,
        scanningAllSecurity: false,

        // Data collections
        summary: {
            monitors_total: 0, websites_total: 0, subdomains_total: 0,
            monitors_up: 0, monitors_degraded: 0, monitors_down: 0,
            avg_uptime: 100, avg_response_ms: 0,
            emails_total: 0, emails_healthy: 0, emails_warning: 0, emails_critical: 0,
            tickets_total: 0, tickets_active: 0, tickets_resolved: 0,
            tickets_bug: 0, tickets_feature: 0,
            security_avg_score: 100, security_malware_alerts: 0,
            security_ddos_alerts: 0, security_xss_alerts: 0, security_active_events: 0,
        },
        monitors: [],
        emails: [],
        tickets: [],
        securityScans: [],
        securityEvents: [],
        chartData: [],
        users: [],
        responseChart: null,

        // Filters
        monitorFilter: 'all',
        monitorSearch: '',
        ticketView: 'kanban',
        ticketCatFilter: 'all',
        ticketPrioFilter: 'all',
        ticketSearch: '',
        securityFilter: 'all',

        // Modals
        monitorModal: { open: false, saving: false, form: {} },
        logsModal: { open: false, loading: false, monitor: null, logs: [] },
        emailModal: { open: false, saving: false, form: {} },
        ticketModal: { open: false, saving: false, form: {} },
        ticketDetail: { open: false, loading: false, ticket: null, comments: [], newComment: '', posting: false },
        securityModal: { open: false, saving: false, form: {} },
        userModal: { open: false, saving: false, form: {} },

        // Toast notifications
        toasts: [],

        async init() {
            const saved = localStorage.getItem('dashops_lang');
            if (saved && window.DASHOPS_I18N && window.DASHOPS_I18N[saved]) {
                this.lang = saved;
            } else {
                this.lang = 'en';
            }
            document.documentElement.lang = this.lang;
            await this.checkSession();
        },

        setLang(code) {
            if (!window.DASHOPS_I18N || !window.DASHOPS_I18N[code]) return;
            this.lang = code;
            this.langMenuOpen = false;
            localStorage.setItem('dashops_lang', code);
            document.documentElement.lang = code;
            if (this.activeTab === 'overview' && this.user) {
                this.$nextTick(() => this.renderChart());
            }
        },

        t(key, vars = null) {
            const dict = (window.DASHOPS_I18N && window.DASHOPS_I18N[this.lang]) || (window.DASHOPS_I18N && window.DASHOPS_I18N.en) || {};
            const fallback = (window.DASHOPS_I18N && window.DASHOPS_I18N.en) || {};
            let text = dict[key] ?? fallback[key] ?? key;
            if (vars && typeof text === 'string') {
                Object.keys(vars).forEach(k => {
                    text = text.replace(new RegExp(`\\{${k}\\}`, 'g'), vars[k]);
                });
            }
            return text;
        },

        async api(action, options = {}) {
            const method = options.method || (options.body ? 'POST' : 'GET');
            const fetchOpts = {
                method,
                headers: { 'Accept': 'application/json' },
            };
            if (options.body) {
                fetchOpts.headers['Content-Type'] = 'application/json';
                fetchOpts.body = JSON.stringify(options.body);
            }
            const res = await fetch(`api.php?action=${encodeURIComponent(action)}${options.query || ''}`, fetchOpts);
            const data = await res.json();
            if (!res.ok || !data.ok) {
                throw new Error(data.error || 'Server error occurred.');
            }
            return data;
        },

        toast(message, type = 'success') {
            const id = Date.now() + Math.random();
            this.toasts.push({ id, message, type });
            setTimeout(() => {
                this.toasts = this.toasts.filter(t => t.id !== id);
            }, 4000);
        },

        // ==================== AUTH ====================
        async checkSession() {
            this.loadingAuth = true;
            try {
                const res = await this.api('me');
                this.user = res.user;
                if (this.user) {
                    await this.loadDashboard();
                }
            } catch (e) {
                this.user = null;
            } finally {
                this.loadingAuth = false;
            }
        },

        quickFill(role) {
            const creds = {
                admin: ['admin@dash.local', 'admin123'],
                developer: ['dev@dash.local', 'dev123'],
                client: ['client@dash.local', 'client123'],
            };
            this.loginForm.email = creds[role][0];
            this.loginForm.password = creds[role][1];
            this.loginError = '';
        },

        async submitLogin() {
            this.loginBusy = true;
            this.loginError = '';
            try {
                const res = await this.api('login', { body: this.loginForm });
                this.user = res.user;
                this.loginForm = { email: '', password: '' };
                this.activeTab = 'overview';
                this.toast(this.t('toastWelcome', { name: this.user.name }));
                await this.loadDashboard();
            } catch (e) {
                this.loginError = e.message;
            } finally {
                this.loginBusy = false;
            }
        },

        async logout() {
            try {
                await this.api('logout', { method: 'POST' });
            } catch (e) {}
            this.user = null;
            if (this.responseChart) {
                this.responseChart.destroy();
                this.responseChart = null;
            }
            this.toast(this.t('toastLoggedOut'), 'info');
        },

        canManageMonitors() {
            return this.user && ['admin', 'developer'].includes(this.user.role);
        },

        isAdmin() {
            return this.user && this.user.role === 'admin';
        },

        // ==================== DATA LOAD ====================
        async loadDashboard() {
            this.loadingData = true;
            try {
                const data = await this.api('dashboard');
                this.summary = data.summary;
                this.monitors = data.monitors;
                this.emails = data.emails;
                this.tickets = data.tickets;
                this.securityScans = data.security_scans || [];
                this.securityEvents = data.security_events || [];
                this.chartData = data.chart;
                this.users = data.users;
                this.$nextTick(() => this.renderChart());
            } catch (e) {
                this.toast(e.message, 'error');
            } finally {
                this.loadingData = false;
            }
        },

        renderChart() {
            const canvas = document.getElementById('responseChart');
            if (!canvas || typeof Chart === 'undefined') return;

            if (this.responseChart) {
                this.responseChart.destroy();
            }

            const labels = this.chartData.map(r => (r.bucket || '').slice(11, 16) || r.bucket);
            const avgMs = this.chartData.map(r => Number(r.avg_ms || 0));

            const ctx = canvas.getContext('2d');
            const gradient = ctx.createLinearGradient(0, 0, 0, 220);
            gradient.addColorStop(0, 'rgba(99, 102, 241, 0.35)');
            gradient.addColorStop(1, 'rgba(99, 102, 241, 0.0)');

            this.responseChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels,
                    datasets: [{
                        label: this.t('chartDatasetLabel'),
                        data: avgMs,
                        borderColor: '#818cf8',
                        backgroundColor: gradient,
                        borderWidth: 2.5,
                        tension: 0.35,
                        fill: true,
                        pointRadius: 3,
                        pointBackgroundColor: '#6366f1',
                        pointHoverRadius: 5,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#0f172a',
                            borderColor: 'rgba(148,163,184,0.2)',
                            borderWidth: 1,
                            titleColor: '#f8fafc',
                            bodyColor: '#cbd5e1',
                            callbacks: {
                                label: (c) => ` ${c.parsed.y} ms`
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: { color: 'rgba(148,163,184,0.06)' },
                            ticks: { color: '#94a3b8', font: { size: 11 } }
                        },
                        y: {
                            beginAtZero: true,
                            grid: { color: 'rgba(148,163,184,0.08)' },
                            ticks: { color: '#94a3b8', font: { size: 11 }, callback: v => `${v}ms` }
                        }
                    }
                }
            });
        },

        // ==================== COMPUTED FILTERS ====================
        get primaryWebsites() {
            return this.monitors.filter(m => m.type === 'website');
        },

        get filteredMonitors() {
            return this.monitors.filter(m => {
                if (this.monitorFilter === 'website' && m.type !== 'website') return false;
                if (this.monitorFilter === 'subdomain' && m.type !== 'subdomain') return false;
                if (this.monitorFilter === 'issue' && !['down', 'degraded'].includes(m.status)) return false;
                if (this.monitorSearch.trim()) {
                    const q = this.monitorSearch.toLowerCase();
                    return (m.name || '').toLowerCase().includes(q)
                        || (m.url || '').toLowerCase().includes(q)
                        || (m.parent_name || '').toLowerCase().includes(q);
                }
                return true;
            });
        },

        get incidentItems() {
            const monIssues = this.monitors
                .filter(m => ['down', 'degraded'].includes(m.status))
                .map(m => ({
                    kind: 'monitor',
                    id: m.id,
                    title: m.name,
                    subtitle: m.url,
                    severity: m.status === 'down' ? 'critical' : 'warning',
                    detail: m.last_error || (m.status === 'down' ? 'Website unreachable' : 'Degraded performance'),
                    raw: m,
                }));
            const emailIssues = this.emails
                .filter(e => ['critical', 'warning'].includes(e.status))
                .map(e => ({
                    kind: 'email',
                    id: e.id,
                    title: `Email: ${e.domain}`,
                    subtitle: `${e.mail_host} (Score ${e.deliverability_score}/100)`,
                    severity: e.status,
                    detail: e.notes || 'Email DNS/Port configuration requires attention',
                    raw: e,
                }));
            return [...monIssues, ...emailIssues];
        },

        get filteredTickets() {
            return this.tickets.filter(t => {
                if (this.ticketCatFilter !== 'all' && t.category !== this.ticketCatFilter) return false;
                if (this.ticketPrioFilter !== 'all' && t.priority !== this.ticketPrioFilter) return false;
                if (this.ticketSearch.trim()) {
                    const q = this.ticketSearch.toLowerCase();
                    return (t.title || '').toLowerCase().includes(q)
                        || (t.ticket_code || '').toLowerCase().includes(q)
                        || (t.description || '').toLowerCase().includes(q);
                }
                return true;
            });
        },

        ticketsByStatus(status) {
            if (status === 'resolved') {
                return this.filteredTickets.filter(t => ['resolved', 'closed'].includes(t.status));
            }
            return this.filteredTickets.filter(t => t.status === status);
        },

        get filteredSecurityEvents() {
            if (this.securityFilter === 'all') return this.securityEvents;
            return this.securityEvents.filter(e => e.threat_type === this.securityFilter);
        },

        // ==================== SECURITY ACTIONS (VIRUS / DDOS / XSS) ====================
        async scanSecurity(monitorId) {
            this.checkingIds['s_' + monitorId] = true;
            try {
                const res = await this.api('security_scan', { body: { monitor_id: monitorId } });
                this.toast(this.t('toastSecScanned', {
                    name: res.scan.monitor_name,
                    score: res.scan.security_score,
                }));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            } finally {
                this.checkingIds['s_' + monitorId] = false;
            }
        },

        async scanAllSecurity() {
            this.scanningAllSecurity = true;
            try {
                const res = await this.api('security_scan_all', { method: 'POST' });
                this.toast(this.t('toastSecScannedAll', { count: res.scanned }));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            } finally {
                this.scanningAllSecurity = false;
            }
        },

        openSecurityModal() {
            this.securityModal.form = {
                monitor_id: this.monitors[0]?.id || '',
                threat_type: 'xss',
                severity: 'high',
                source_ip: '',
                endpoint: '/',
                action_taken: 'blocked',
                payload_summary: '',
            };
            this.securityModal.open = true;
        },

        async saveSecurityEvent() {
            this.securityModal.saving = true;
            try {
                await this.api('security_event_save', { body: this.securityModal.form });
                this.securityModal.open = false;
                this.toast(this.t('toastSecEventSaved'));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            } finally {
                this.securityModal.saving = false;
            }
        },

        async updateSecurityEventStatus(id, status) {
            try {
                await this.api('security_event_status', { body: { id, status } });
                this.toast(this.t('toastSecEventUpdated'));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            }
        },

        async deleteSecurityEvent(ev) {
            if (!confirm(this.t('confirmDeleteSecEvent'))) return;
            try {
                await this.api('security_event_delete', { body: { id: ev.id } });
                this.toast(this.t('toastSecEventDeleted'));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            }
        },

        createTicketFromSecurityScan(sc) {
            const issues = [];
            if (sc.malware_status !== 'clean') issues.push(`Malware: ${sc.malware_status.toUpperCase()} (${(sc.malware_findings_parsed || []).join(', ')})`);
            if (sc.ddos_status !== 'normal') issues.push(`DDoS: ${sc.ddos_status.toUpperCase()} (${sc.req_per_min} req/min, WAF: ${sc.waf_detected})`);
            if (sc.xss_status !== 'protected') issues.push(`XSS Headers: ${sc.xss_headers_score}/100 (Missing: ${(sc.missing_headers_parsed || []).join(', ')})`);

            this.openTicketModal(null, {
                title: this.t('prefillSecTitle', { type: 'Virus/DDoS/XSS', target: sc.monitor_name }),
                description: this.t('prefillSecDesc', {
                    target: `${sc.monitor_name} (${sc.monitor_url})`,
                    type: 'Security Audit',
                    severity: sc.overall_status.toUpperCase(),
                    details: issues.join('\n') || `Security Score: ${sc.security_score}/100`,
                }),
                category: sc.ddos_status === 'under_attack' ? 'downtime' : 'bug',
                priority: sc.overall_status === 'critical' ? 'critical' : 'high',
                related_monitor_id: sc.monitor_id,
            });
        },

        createTicketFromSecurityEvent(ev) {
            this.openTicketModal(null, {
                title: this.t('prefillSecTitle', { type: ev.threat_type.toUpperCase(), target: ev.monitor_name || ev.endpoint }),
                description: this.t('prefillSecDesc', {
                    target: `${ev.monitor_name || 'Target'} (${ev.endpoint})`,
                    type: ev.threat_type.toUpperCase(),
                    severity: ev.severity.toUpperCase(),
                    details: `Source IP: ${ev.source_ip || '-'}\nAction: ${ev.action_taken}\n${ev.payload_summary}`,
                }),
                category: ev.threat_type === 'ddos' ? 'downtime' : 'bug',
                priority: ev.severity === 'critical' ? 'critical' : 'high',
                related_monitor_id: ev.monitor_id || '',
            });
        },

        threatBadge(type) {
            const map = {
                malware: 'bg-rose-500/20 text-rose-300 border-rose-500/40',
                ddos: 'bg-orange-500/20 text-orange-300 border-orange-500/40',
                xss: 'bg-purple-500/20 text-purple-300 border-purple-500/40',
                sqli: 'bg-red-500/20 text-red-300 border-red-500/40',
                bruteforce: 'bg-amber-500/20 text-amber-300 border-amber-500/40',
            };
            return map[type] || 'bg-slate-700 text-slate-300 border-slate-600';
        },

        // ==================== MONITOR ACTIONS ====================
        openMonitorModal(mon = null) {
            this.monitorModal.form = mon ? {
                id: mon.id,
                name: mon.name,
                url: mon.url,
                type: mon.type,
                parent_id: mon.parent_id || '',
                check_interval_min: mon.check_interval_min || 5,
                check_now: false,
            } : {
                id: null,
                name: '',
                url: 'https://',
                type: 'website',
                parent_id: '',
                check_interval_min: 5,
                check_now: true,
            };
            this.monitorModal.open = true;
        },

        async saveMonitor() {
            this.monitorModal.saving = true;
            try {
                await this.api('monitor_save', { body: this.monitorModal.form });
                this.monitorModal.open = false;
                this.toast(this.t('toastMonitorSaved'));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            } finally {
                this.monitorModal.saving = false;
            }
        },

        async checkMonitor(id) {
            this.checkingIds['m_' + id] = true;
            try {
                const res = await this.api('monitor_check', { body: { id } });
                this.toast(this.t('toastMonitorChecked', {
                    name: res.monitor.name,
                    status: res.monitor.status.toUpperCase(),
                    ms: res.monitor.response_time_ms,
                }));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            } finally {
                this.checkingIds['m_' + id] = false;
            }
        },

        async checkAllMonitors() {
            this.checkingAllMonitors = true;
            try {
                const res = await this.api('monitors_check_all', { method: 'POST' });
                this.toast(this.t('toastMonitorsCheckedAll', { count: res.checked }));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            } finally {
                this.checkingAllMonitors = false;
            }
        },

        async deleteMonitor(mon) {
            if (!confirm(this.t('confirmDeleteMonitor', { name: mon.name }))) return;
            try {
                await this.api('monitor_delete', { body: { id: mon.id } });
                this.toast(this.t('toastMonitorDeleted'));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            }
        },

        async openMonitorLogs(mon) {
            this.logsModal = { open: true, loading: true, monitor: mon, logs: [] };
            try {
                const res = await this.api('monitor_logs', { query: `&id=${mon.id}` });
                this.logsModal.logs = res.logs;
            } catch (e) {
                this.toast(e.message, 'error');
            } finally {
                this.logsModal.loading = false;
            }
        },

        // ==================== EMAIL ACTIONS ====================
        openEmailModal(em = null) {
            this.emailModal.form = em ? {
                id: em.id,
                domain: em.domain,
                email_address: em.email_address || '',
                webmail_url: em.webmail_url || '',
                mail_host: em.mail_host,
                smtp_port: em.smtp_port,
                imap_port: em.imap_port,
                pop3_port: em.pop3_port,
                notes: em.notes || '',
                check_now: false,
            } : {
                id: null,
                domain: 'salisdev.com',
                email_address: '',
                webmail_url: 'https://verona.sg.domainesia.com:2096',
                mail_host: 'mail.salisdev.com',
                smtp_port: 465,
                imap_port: 993,
                pop3_port: 995,
                notes: 'cPanel Webmail (Roundcube)',
                check_now: true,
            };
            this.emailModal.open = true;
        },

        async saveEmail() {
            this.emailModal.saving = true;
            try {
                await this.api('email_save', { body: this.emailModal.form });
                this.emailModal.open = false;
                this.toast(this.t('toastEmailSaved'));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            } finally {
                this.emailModal.saving = false;
            }
        },

        async checkEmail(id) {
            this.checkingIds['e_' + id] = true;
            try {
                const res = await this.api('email_check', { body: { id } });
                this.toast(this.t('toastEmailChecked', {
                    domain: res.email.domain,
                    score: res.email.deliverability_score,
                    status: res.email.status.toUpperCase(),
                }));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            } finally {
                this.checkingIds['e_' + id] = false;
            }
        },

        async checkAllEmails() {
            this.checkingAllEmails = true;
            try {
                const res = await this.api('emails_check_all', { method: 'POST' });
                this.toast(this.t('toastEmailsCheckedAll', { count: res.checked }));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            } finally {
                this.checkingAllEmails = false;
            }
        },

        async deleteEmail(em) {
            if (!confirm(this.t('confirmDeleteEmail', { domain: em.domain }))) return;
            try {
                await this.api('email_delete', { body: { id: em.id } });
                this.toast(this.t('toastEmailDeleted'));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            }
        },

        // ==================== TICKET ACTIONS ====================
        openTicketModal(ticket = null, prefill = null) {
            if (ticket) {
                this.ticketModal.form = {
                    id: ticket.id,
                    title: ticket.title,
                    description: ticket.description,
                    category: ticket.category,
                    priority: ticket.priority,
                    status: ticket.status,
                    related_monitor_id: ticket.related_monitor_id || '',
                    related_email_id: ticket.related_email_id || '',
                    assigned_to: ticket.assigned_to || '',
                    due_date: ticket.due_date || '',
                };
            } else {
                this.ticketModal.form = {
                    id: null,
                    title: prefill?.title || '',
                    description: prefill?.description || '',
                    category: prefill?.category || 'bug',
                    priority: prefill?.priority || 'medium',
                    status: 'open',
                    related_monitor_id: prefill?.related_monitor_id || '',
                    related_email_id: prefill?.related_email_id || '',
                    assigned_to: '',
                    due_date: '',
                };
            }
            this.ticketModal.open = true;
        },

        createTicketFromMonitor(mon) {
            const isDown = mon.status === 'down';
            this.openTicketModal(null, {
                title: isDown
                    ? this.t('prefillDowntimeTitle', { name: mon.name })
                    : this.t('prefillPerfTitle', { name: mon.name }),
                description: this.t('prefillMonitorDesc', {
                    type: mon.type,
                    name: mon.name,
                    url: mon.url,
                    status: mon.status.toUpperCase(),
                    http: mon.http_code || '-',
                    ms: mon.response_time_ms || '-',
                    err: mon.last_error || '-',
                }),
                category: isDown ? 'downtime' : 'bug',
                priority: isDown ? 'critical' : 'high',
                related_monitor_id: mon.id,
            });
        },

        createTicketFromEmail(em) {
            this.openTicketModal(null, {
                title: this.t('prefillEmailTitle', { domain: em.domain }),
                description: this.t('prefillEmailDesc', {
                    domain: em.domain,
                    host: em.mail_host,
                    score: em.deliverability_score,
                    mx: em.mx_status ? 'OK' : 'MISSING',
                    spf: em.spf_status ? 'OK' : 'MISSING',
                    dmarc: em.dmarc_status ? 'OK' : 'MISSING',
                    port: em.smtp_port,
                    smtp: em.smtp_open ? 'OPEN' : 'CLOSED',
                }),
                category: 'email_issue',
                priority: em.status === 'critical' ? 'critical' : 'high',
                related_email_id: em.id,
            });
        },

        async saveTicket() {
            this.ticketModal.saving = true;
            try {
                await this.api('ticket_save', { body: this.ticketModal.form });
                this.ticketModal.open = false;
                this.toast(this.t('toastTicketSaved'));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            } finally {
                this.ticketModal.saving = false;
            }
        },

        async updateTicketStatus(ticketId, newStatus) {
            try {
                await this.api('ticket_status', { body: { id: ticketId, status: newStatus } });
                this.toast(this.t('toastTicketStatusUpdated'));
                await this.loadDashboard();
                if (this.ticketDetail.open && this.ticketDetail.ticket?.id === ticketId) {
                    await this.openTicketDetail(ticketId);
                }
            } catch (e) {
                this.toast(e.message, 'error');
            }
        },

        async deleteTicket(ticket) {
            if (!confirm(this.t('confirmDeleteTicket', { code: ticket.ticket_code, title: ticket.title }))) return;
            try {
                await this.api('ticket_delete', { body: { id: ticket.id } });
                this.ticketDetail.open = false;
                this.toast(this.t('toastTicketDeleted'));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            }
        },

        async openTicketDetail(ticketId) {
            this.ticketDetail.open = true;
            this.ticketDetail.loading = true;
            this.ticketDetail.newComment = '';
            try {
                const res = await this.api('ticket_detail', { query: `&id=${ticketId}` });
                this.ticketDetail.ticket = res.ticket;
                this.ticketDetail.comments = res.comments;
            } catch (e) {
                this.toast(e.message, 'error');
                this.ticketDetail.open = false;
            } finally {
                this.ticketDetail.loading = false;
            }
        },

        async postComment() {
            if (!this.ticketDetail.newComment.trim() || !this.ticketDetail.ticket) return;
            this.ticketDetail.posting = true;
            try {
                await this.api('ticket_comment', {
                    body: {
                        ticket_id: this.ticketDetail.ticket.id,
                        comment: this.ticketDetail.newComment,
                    }
                });
                this.ticketDetail.newComment = '';
                await this.openTicketDetail(this.ticketDetail.ticket.id);
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            } finally {
                this.ticketDetail.posting = false;
            }
        },

        // ==================== USER MANAGEMENT ====================
        openUserModal(u = null) {
            this.userModal.form = u ? {
                id: u.id,
                name: u.name,
                email: u.email,
                role: u.role,
                password: '',
                avatar_color: u.avatar_color || '#6366f1',
            } : {
                id: null,
                name: '',
                email: '',
                role: 'developer',
                password: '',
                avatar_color: '#10b981',
            };
            this.userModal.open = true;
        },

        async saveUser() {
            this.userModal.saving = true;
            try {
                await this.api('user_save', { body: this.userModal.form });
                this.userModal.open = false;
                this.toast(this.t('toastUserSaved'));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            } finally {
                this.userModal.saving = false;
            }
        },

        async deactivateUser(u) {
            if (!confirm(this.t('confirmDeactivateUser', { name: u.name }))) return;
            try {
                await this.api('user_delete', { body: { id: u.id } });
                this.toast(this.t('toastUserDeactivated'));
                await this.loadDashboard();
            } catch (e) {
                this.toast(e.message, 'error');
            }
        },

        // ==================== HELPERS ====================
        categoryLabel(cat) {
            const map = {
                bug: this.t('catBug'),
                feature: this.t('catFeature'),
                downtime: this.t('catDowntime'),
                email_issue: this.t('catEmail'),
                maintenance: this.t('catMaintenance'),
            };
            return map[cat] || cat;
        },

        categoryBadge(cat) {
            const map = {
                bug: 'bg-rose-500/15 text-rose-300 border-rose-500/30',
                feature: 'bg-indigo-500/15 text-indigo-300 border-indigo-500/30',
                downtime: 'bg-red-500/20 text-red-300 border-red-500/40',
                email_issue: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
                maintenance: 'bg-cyan-500/15 text-cyan-300 border-cyan-500/30',
            };
            return map[cat] || 'bg-slate-700 text-slate-300 border-slate-600';
        },

        priorityBadge(prio) {
            const map = {
                critical: 'bg-red-600/20 text-red-300 border-red-500/40',
                high: 'bg-orange-500/20 text-orange-300 border-orange-500/40',
                medium: 'bg-sky-500/15 text-sky-300 border-sky-500/30',
                low: 'bg-slate-600/30 text-slate-300 border-slate-500/30',
            };
            return map[prio] || '';
        },

        statusLabel(st) {
            const map = {
                open: this.t('stOpen'),
                in_progress: this.t('stInProgress'),
                review: this.t('stReview'),
                resolved: this.t('stResolved'),
                closed: this.t('stClosed'),
            };
            return map[st] || st;
        },

        roleLabel(role) {
            const map = {
                admin: this.t('roleAdmin'),
                developer: this.t('roleDev'),
                client: this.t('roleClient'),
            };
            return map[role] || role;
        },

        initials(name) {
            if (!name) return '?';
            return name.split(' ').map(w => w[0]).join('').slice(0, 2).toUpperCase();
        },

        formatTime(dt) {
            if (!dt) return this.t('notCheckedYet');
            return dt.replace('T', ' ').slice(0, 16);
        },

        whatsappUrl(customText = null) {
            const msg = customText || this.t('waDefaultGreeting');
            return `https://wa.me/${this.whatsappNumber}?text=${encodeURIComponent(msg)}`;
        },

        whatsappTicketUrl(tk) {
            if (!tk) return this.whatsappUrl();
            const msg = this.t('waTicketMsg', {
                code: tk.ticket_code,
                title: tk.title,
                category: this.categoryLabel(tk.category),
                priority: (tk.priority || '').toUpperCase(),
                status: this.statusLabel(tk.status),
            });
            return this.whatsappUrl(msg);
        }
    };
}
