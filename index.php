<?php
declare(strict_types=1);
// Ensure database & seed exist on first load
require_once __DIR__ . '/config/database.php';
Database::getConnection();
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Salis Monitoring — Website, Subdomain, Email & Ticketing</title>
    <link rel="icon" type="image/x-icon" href="favicon.ico?v=2">
    <link rel="icon" type="image/png" sizes="64x64" href="assets/img/favicon.png?v=2">
    <link rel="apple-touch-icon" sizes="256x256" href="assets/img/salis-logo.png?v=2">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        slate: { 850: '#161f32', 950: '#0b1120' }
                    }
                }
            }
        };
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.3/dist/cdn.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="bg-slate-950 text-slate-200 antialiased min-h-screen" x-data="dashboardApp()" x-init="init()">

    <!-- ==================== TOAST NOTIFICATIONS ==================== -->
    <div class="fixed top-4 right-4 z-50 flex flex-col gap-2 max-w-sm w-full pointer-events-none">
        <template x-for="tItem in toasts" :key="tItem.id">
            <div x-transition
                 class="pointer-events-auto px-4 py-3 rounded-xl border shadow-xl backdrop-blur-md text-sm font-medium flex items-center gap-3"
                 :class="{
                    'bg-emerald-950/90 border-emerald-500/40 text-emerald-200': tItem.type === 'success',
                    'bg-rose-950/90 border-rose-500/40 text-rose-200': tItem.type === 'error',
                    'bg-slate-900/95 border-indigo-500/40 text-slate-200': tItem.type === 'info'
                 }">
                <span class="w-2 h-2 rounded-full shrink-0"
                      :class="{ 'bg-emerald-400': tItem.type==='success', 'bg-rose-400': tItem.type==='error', 'bg-indigo-400': tItem.type==='info' }"></span>
                <span x-text="tItem.message" class="flex-1"></span>
            </div>
        </template>
    </div>

    <!-- ==================== INITIAL LOADING ==================== -->
    <div x-show="loadingAuth" class="min-h-screen flex items-center justify-center">
        <div class="flex flex-col items-center gap-3">
            <div class="w-10 h-10 border-4 border-indigo-500/30 border-t-indigo-500 rounded-full animate-spin"></div>
            <p class="text-slate-400 text-sm" x-text="t('loadingApp')"></p>
        </div>
    </div>

    <!-- ==================== LOGIN SCREEN ==================== -->
    <div x-show="!loadingAuth && !user" x-cloak class="min-h-screen flex items-center justify-center p-4 relative overflow-hidden">
        <div class="absolute inset-0 bg-[radial-gradient(ellipse_at_top,_rgba(99,102,241,0.16),_transparent_55%)] pointer-events-none"></div>

        <!-- Language Switcher Dropdown (Login Top-Right) -->
        <div class="fixed top-4 right-4 z-20" @click.outside="langMenuOpen = false">
            <button type="button" @click="langMenuOpen = !langMenuOpen"
                    class="flex items-center gap-2 px-3 py-2 rounded-xl bg-slate-900/90 hover:bg-slate-800/90 border border-slate-700/80 text-xs font-medium text-slate-200 backdrop-blur-md shadow-lg transition">
                <span x-html="currentLang.flagSvg" class="flex items-center"></span>
                <span x-text="currentLang.name"></span>
                <svg class="w-3.5 h-3.5 text-slate-400 transition-transform" :class="langMenuOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/></svg>
            </button>
            <div x-show="langMenuOpen" x-transition x-cloak
                 class="absolute right-0 mt-2 w-44 rounded-xl bg-slate-900/95 border border-slate-700/80 shadow-2xl backdrop-blur-md py-1.5 z-50">
                <template x-for="l in supportedLangs" :key="l.code">
                    <button type="button" @click="setLang(l.code)"
                            class="w-full px-3 py-2 text-left text-xs flex items-center justify-between gap-2 hover:bg-slate-800/80 transition"
                            :class="lang === l.code ? 'text-indigo-300 bg-indigo-500/10 font-semibold' : 'text-slate-300'">
                        <span class="flex items-center gap-2.5">
                            <span x-html="l.flagSvg" class="flex items-center"></span>
                            <span x-text="l.name"></span>
                        </span>
                        <svg x-show="lang === l.code" class="w-3.5 h-3.5 text-indigo-400" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                    </button>
                </template>
            </div>
        </div>

        <div class="glass-card rounded-2xl max-w-md w-full p-8 relative z-10">
            <div class="flex items-center gap-3.5 mb-6">
                <div class="w-12 h-12 rounded-xl bg-slate-900/90 border border-cyan-500/30 p-1.5 flex items-center justify-center shadow-lg shadow-cyan-500/15 shrink-0">
                    <img src="assets/img/salis-logo.png" alt="Salis Monitoring" class="w-full h-full object-contain">
                </div>
                <div>
                    <h1 class="text-xl font-bold text-white tracking-tight">Salis Monitoring</h1>
                    <p class="text-xs text-slate-400" x-text="t('loginSubtitle')"></p>
                </div>
            </div>

            <form @submit.prevent="submitLogin" class="space-y-4">
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1.5" x-text="t('emailLabel')"></label>
                    <input type="email" x-model="loginForm.email" required :placeholder="t('emailPlaceholder')"
                           class="w-full px-3.5 py-2.5 rounded-xl bg-slate-900/90 border border-slate-700/80 text-white text-sm focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1.5" x-text="t('passwordLabel')"></label>
                    <input type="password" x-model="loginForm.password" required placeholder="••••••••"
                           class="w-full px-3.5 py-2.5 rounded-xl bg-slate-900/90 border border-slate-700/80 text-white text-sm focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                </div>

                <div x-show="loginError" x-text="loginError"
                     class="text-xs text-rose-300 bg-rose-500/15 border border-rose-500/30 rounded-lg px-3 py-2"></div>

                <button type="submit" :disabled="loginBusy"
                        class="w-full py-2.5 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white font-semibold text-sm transition shadow-lg shadow-indigo-600/25">
                    <span x-show="!loginBusy" x-text="t('signIn')"></span>
                    <span x-show="loginBusy" x-text="t('verifying')"></span>
                </button>
            </form>

            <div class="mt-6 pt-5 border-t border-slate-800">
                <p class="text-xs text-slate-400 mb-2.5 text-center" x-text="t('demoAccountsTitle')"></p>
                <div class="grid grid-cols-3 gap-2">
                    <button type="button" @click="quickFill('admin')"
                            class="px-2.5 py-2 rounded-lg bg-indigo-500/10 hover:bg-indigo-500/20 border border-indigo-500/30 text-indigo-300 text-xs font-medium transition"
                            x-text="t('roleAdminShort')"></button>
                    <button type="button" @click="quickFill('developer')"
                            class="px-2.5 py-2 rounded-lg bg-emerald-500/10 hover:bg-emerald-500/20 border border-emerald-500/30 text-emerald-300 text-xs font-medium transition"
                            x-text="t('roleDevShort')"></button>
                    <button type="button" @click="quickFill('client')"
                            class="px-2.5 py-2 rounded-lg bg-amber-500/10 hover:bg-amber-500/20 border border-amber-500/30 text-amber-300 text-xs font-medium transition"
                            x-text="t('roleClientShort')"></button>
                </div>
            </div>
        </div>
    </div>

    <!-- ==================== MAIN DASHBOARD SHELL ==================== -->
    <div x-show="!loadingAuth && user" x-cloak class="min-h-screen flex">

        <!-- Sidebar -->
        <aside class="fixed inset-y-0 left-0 z-40 w-64 bg-slate-900/95 border-r border-slate-800/80 flex flex-col transition-transform duration-200 lg:translate-x-0"
               :class="mobileMenuOpen ? 'translate-x-0' : '-translate-x-full'">
            <!-- Brand -->
            <div class="h-16 px-4 flex items-center justify-between border-b border-slate-800/80">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-10 h-10 rounded-xl bg-slate-950/90 border border-cyan-500/30 p-1 flex items-center justify-center shadow-md shadow-cyan-500/10 shrink-0">
                        <img src="assets/img/salis-logo.png" alt="Salis Monitoring" class="w-full h-full object-contain">
                    </div>
                    <div class="min-w-0">
                        <div class="font-bold text-white text-sm leading-tight truncate">Salis Monitoring</div>
                        <div class="text-[11px] text-slate-400 truncate" x-text="t('brandSubtitle')"></div>
                    </div>
                </div>
                <button @click="mobileMenuOpen = false" class="lg:hidden text-slate-400 hover:text-white">✕</button>
            </div>

            <!-- Nav Links -->
            <nav class="flex-1 p-3 space-y-1 overflow-y-auto">
                <button @click="activeTab = 'overview'; mobileMenuOpen = false; $nextTick(() => renderChart())"
                        class="w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-medium transition"
                        :class="activeTab === 'overview' ? 'bg-indigo-600/20 text-indigo-300 border border-indigo-500/30' : 'text-slate-400 hover:bg-slate-800/70 hover:text-slate-200'">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z"/></svg>
                    <span class="truncate" x-text="t('navOverview')"></span>
                </button>

                <button @click="activeTab = 'monitors'; mobileMenuOpen = false"
                        class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-sm font-medium transition"
                        :class="activeTab === 'monitors' ? 'bg-indigo-600/20 text-indigo-300 border border-indigo-500/30' : 'text-slate-400 hover:bg-slate-800/70 hover:text-slate-200'">
                    <span class="flex items-center gap-3 min-w-0">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9.004 9.004 0 008.716-6.747M12 21a9.004 9.004 0 01-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 017.843 4.582M12 3a8.997 8.997 0 00-7.843 4.582m15.686 0A11.953 11.953 0 0112 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0121 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0112 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 013 12c0-1.605.42-3.113 1.157-4.418"/></svg>
                        <span class="truncate" x-text="t('navMonitors')"></span>
                    </span>
                    <span class="text-[11px] px-2 py-0.5 rounded-full shrink-0"
                          :class="summary.monitors_down > 0 ? 'bg-rose-500/20 text-rose-300' : 'bg-slate-800 text-slate-400'"
                          x-text="summary.monitors_total"></span>
                </button>

                <button @click="activeTab = 'emails'; mobileMenuOpen = false"
                        class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-sm font-medium transition"
                        :class="activeTab === 'emails' ? 'bg-indigo-600/20 text-indigo-300 border border-indigo-500/30' : 'text-slate-400 hover:bg-slate-800/70 hover:text-slate-200'">
                    <span class="flex items-center gap-3 min-w-0">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75"/></svg>
                        <span class="truncate" x-text="t('navEmails')"></span>
                    </span>
                    <span class="text-[11px] px-2 py-0.5 rounded-full shrink-0"
                          :class="summary.emails_critical > 0 ? 'bg-rose-500/20 text-rose-300' : 'bg-slate-800 text-slate-400'"
                          x-text="summary.emails_total"></span>
                </button>

                <button @click="activeTab = 'security'; mobileMenuOpen = false"
                        class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-sm font-medium transition"
                        :class="activeTab === 'security' ? 'bg-indigo-600/20 text-indigo-300 border border-indigo-500/30' : 'text-slate-400 hover:bg-slate-800/70 hover:text-slate-200'">
                    <span class="flex items-center gap-3 min-w-0">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg>
                        <span class="truncate" x-text="t('navSecurity')"></span>
                    </span>
                    <span class="text-[11px] px-2 py-0.5 rounded-full shrink-0"
                          :class="summary.security_active_events > 0 ? 'bg-rose-500/20 text-rose-300' : 'bg-emerald-500/20 text-emerald-300'"
                          x-text="summary.security_active_events"></span>
                </button>

                <button @click="activeTab = 'tickets'; mobileMenuOpen = false"
                        class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-sm font-medium transition"
                        :class="activeTab === 'tickets' ? 'bg-indigo-600/20 text-indigo-300 border border-indigo-500/30' : 'text-slate-400 hover:bg-slate-800/70 hover:text-slate-200'">
                    <span class="flex items-center gap-3 min-w-0">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 010 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 010-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375z"/></svg>
                        <span class="truncate" x-text="t('navTickets')"></span>
                    </span>
                    <span class="text-[11px] px-2 py-0.5 rounded-full bg-amber-500/20 text-amber-300 shrink-0" x-text="summary.tickets_active"></span>
                </button>

                <template x-if="isAdmin()">
                    <button @click="activeTab = 'users'; mobileMenuOpen = false"
                            class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-sm font-medium transition"
                            :class="activeTab === 'users' ? 'bg-indigo-600/20 text-indigo-300 border border-indigo-500/30' : 'text-slate-400 hover:bg-slate-800/70 hover:text-slate-200'">
                        <span class="flex items-center gap-3 min-w-0">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z"/></svg>
                            <span class="truncate" x-text="t('navUsers')"></span>
                        </span>
                        <span class="text-[11px] px-2 py-0.5 rounded-full bg-slate-800 text-slate-400 shrink-0" x-text="users.length"></span>
                    </button>
                </template>
            </nav>

            <!-- WhatsApp Support Quick Link -->
            <div class="px-3 pb-2">
                <a :href="whatsappUrl()" target="_blank" rel="noopener noreferrer"
                   class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl bg-emerald-500/10 hover:bg-emerald-500/20 border border-emerald-500/30 text-emerald-300 transition group">
                    <span class="w-8 h-8 rounded-lg bg-emerald-500/20 flex items-center justify-center shrink-0 group-hover:scale-105 transition">
                        <svg class="w-4 h-4 text-emerald-400" fill="currentColor" viewBox="0 0 24 24"><path d="M12.031 2C6.51 2 2.02 6.49 2.02 12.01c0 1.76.46 3.48 1.33 4.99L2 22l5.14-1.35a9.97 9.97 0 004.89 1.28h.01c5.52 0 10.01-4.49 10.01-10.01 0-2.67-1.04-5.19-2.93-7.08A9.94 9.94 0 0012.03 2zm5.85 14.13c-.25.7-1.45 1.34-2.01 1.42-.51.08-1.17.11-1.89-.12-.44-.14-1-.33-1.72-.64-3.03-1.31-5.01-4.38-5.16-4.58-.15-.2-1.23-1.64-1.23-3.13 0-1.49.78-2.22 1.06-2.52.28-.3.61-.38.81-.38.2 0 .41.01.59.01.19.01.44-.07.69.53.25.61.86 2.1.94 2.25.08.15.13.33.03.53-.1.2-.15.33-.3.51-.15.18-.32.4-.46.54-.15.15-.31.31-.13.61.18.3.79 1.3 1.7 2.11 1.17 1.04 2.16 1.36 2.46 1.51.3.15.48.13.66-.08.18-.2.76-.88.96-1.19.2-.3.41-.25.69-.15.28.1 1.77.84 2.07.99.3.15.51.23.58.35.08.13.08.73-.17 1.43z"/></svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="text-xs font-semibold text-emerald-200 truncate" x-text="t('waSupportLabel')"></div>
                        <div class="text-[11px] font-mono-code text-emerald-400/90 truncate" x-text="whatsappDisplay"></div>
                    </div>
                </a>
            </div>

            <!-- User Profile Footer -->
            <div class="p-3 border-t border-slate-800/80">
                <div class="flex items-center gap-3 px-2 py-2 rounded-xl bg-slate-800/50">
                    <div class="w-9 h-9 rounded-full flex items-center justify-center text-xs font-bold text-white shrink-0"
                         :style="`background-color: ${user?.avatar_color || '#6366f1'}`"
                         x-text="initials(user?.name)"></div>
                    <div class="min-w-0 flex-1">
                        <div class="text-xs font-semibold text-white truncate" x-text="user?.name"></div>
                        <div class="text-[11px] text-slate-400 truncate" x-text="roleLabel(user?.role)"></div>
                    </div>
                    <button @click="logout()" :title="t('logoutTitle')" class="p-1.5 rounded-lg text-slate-400 hover:text-rose-400 hover:bg-slate-700/60 transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9"/></svg>
                    </button>
                </div>
            </div>
        </aside>

        <!-- Main Content Area -->
        <div class="flex-1 lg:pl-64 flex flex-col min-w-0">
            <!-- Topbar -->
            <header class="h-16 sticky top-0 z-30 bg-slate-950/85 backdrop-blur-md border-b border-slate-800/80 px-4 lg:px-8 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <button @click="mobileMenuOpen = true" class="lg:hidden p-2 rounded-lg bg-slate-800 text-slate-300">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/></svg>
                    </button>
                    <div class="min-w-0">
                        <h2 class="text-base font-bold text-white truncate"
                            x-text="activeTab === 'overview' ? t('headerOverview') : activeTab === 'monitors' ? t('headerMonitors') : activeTab === 'emails' ? t('headerEmails') : activeTab === 'security' ? t('headerSecurity') : activeTab === 'tickets' ? t('headerTickets') : t('headerUsers')"></h2>
                        <p class="text-xs text-slate-400 hidden sm:block truncate" x-text="t('headerSubtitle')"></p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <!-- Language Switcher Dropdown -->
                    <div class="relative" @click.outside="langMenuOpen = false">
                        <button type="button" @click="langMenuOpen = !langMenuOpen"
                                class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 border border-slate-700/80 text-xs font-medium text-slate-200 transition">
                            <span x-html="currentLang.flagSvg" class="flex items-center"></span>
                            <span class="hidden sm:inline" x-text="currentLang.name"></span>
                            <span class="sm:hidden" x-text="currentLang.label"></span>
                            <svg class="w-3.5 h-3.5 text-slate-400 transition-transform" :class="langMenuOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/></svg>
                        </button>
                        <div x-show="langMenuOpen" x-transition x-cloak
                             class="absolute right-0 mt-2 w-44 rounded-xl bg-slate-900/95 border border-slate-700/80 shadow-2xl backdrop-blur-md py-1.5 z-50">
                            <template x-for="l in supportedLangs" :key="l.code">
                                <button type="button" @click="setLang(l.code)"
                                        class="w-full px-3 py-2 text-left text-xs flex items-center justify-between gap-2 hover:bg-slate-800/80 transition"
                                        :class="lang === l.code ? 'text-indigo-300 bg-indigo-500/10 font-semibold' : 'text-slate-300'">
                                    <span class="flex items-center gap-2.5">
                                        <span x-html="l.flagSvg" class="flex items-center"></span>
                                        <span x-text="l.name"></span>
                                    </span>
                                    <svg x-show="lang === l.code" class="w-3.5 h-3.5 text-indigo-400" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>

                    <button @click="loadDashboard()" :disabled="loadingData"
                            class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-medium text-slate-200 flex items-center gap-1.5 transition">
                        <svg class="w-3.5 h-3.5" :class="loadingData ? 'animate-spin' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                        <span class="hidden md:inline" x-text="t('refreshBtn')"></span>
                    </button>
                    <button @click="openTicketModal()"
                            class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white flex items-center gap-1.5 shadow-md shadow-indigo-600/25 transition">
                        <span x-text="t('createTicketBtn')"></span>
                    </button>
                </div>
            </header>

            <!-- Page Content -->
            <main class="flex-1 p-4 lg:p-8 space-y-6">

                <!-- ==================== TAB 1: OVERVIEW ==================== -->
                <section x-show="activeTab === 'overview'" class="space-y-6">
                    <!-- KPI Grid -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                        <!-- KPI 1: Website & Subdomain -->
                        <div class="glass-card rounded-2xl p-5">
                            <div class="flex items-center justify-between mb-3">
                                <span class="text-xs font-medium text-slate-400" x-text="t('kpiWebSub')"></span>
                                <span class="w-2.5 h-2.5 rounded-full"
                                      :class="summary.monitors_down > 0 ? 'bg-rose-500 status-dot-pulse' : 'bg-emerald-500 status-dot-pulse'"></span>
                            </div>
                            <div class="flex items-baseline gap-2">
                                <span class="text-2xl font-bold text-white" x-text="`${summary.monitors_up}/${summary.monitors_total}`"></span>
                                <span class="text-xs text-emerald-400 font-medium">UP</span>
                            </div>
                            <div class="mt-3 flex items-center gap-2 text-[11px] text-slate-400 flex-wrap">
                                <span x-text="`${summary.websites_total} ${t('kpiPrimary')}`"></span>
                                <span>•</span>
                                <span x-text="`${summary.subdomains_total} ${t('kpiSubdomain')}`"></span>
                                <span x-show="summary.monitors_down > 0" class="text-rose-400 font-semibold" x-text="`• ${summary.monitors_down} ${t('kpiDown')}`"></span>
                            </div>
                        </div>

                        <!-- KPI 2: Uptime & Latency -->
                        <div class="glass-card rounded-2xl p-5">
                            <div class="flex items-center justify-between mb-3">
                                <span class="text-xs font-medium text-slate-400" x-text="t('kpiAvgUptime')"></span>
                                <span class="text-xs font-mono-code text-cyan-400" x-text="`${summary.avg_response_ms} ms`"></span>
                            </div>
                            <div class="flex items-baseline gap-2">
                                <span class="text-2xl font-bold text-white" x-text="`${summary.avg_uptime}%`"></span>
                                <span class="text-xs text-slate-400">SLA</span>
                            </div>
                            <div class="mt-3 w-full h-1.5 rounded-full bg-slate-800 overflow-hidden">
                                <div class="h-full rounded-full bg-gradient-to-r from-indigo-500 to-emerald-400"
                                     :style="`width: ${Math.min(100, summary.avg_uptime)}%`"></div>
                            </div>
                        </div>

                        <!-- KPI 3: Email Server -->
                        <div class="glass-card rounded-2xl p-5">
                            <div class="flex items-center justify-between mb-3">
                                <span class="text-xs font-medium text-slate-400" x-text="t('kpiEmailServer')"></span>
                                <span class="text-[11px] px-2 py-0.5 rounded-full"
                                      :class="summary.emails_critical > 0 ? 'bg-rose-500/20 text-rose-300' : 'bg-emerald-500/20 text-emerald-300'"
                                      x-text="summary.emails_critical > 0 ? `${summary.emails_critical} ${t('kpiCritical')}` : t('kpiStable')"></span>
                            </div>
                            <div class="flex items-baseline gap-2">
                                <span class="text-2xl font-bold text-white" x-text="`${summary.emails_healthy}/${summary.emails_total}`"></span>
                                <span class="text-xs text-emerald-400 font-medium" x-text="t('kpiHealthy')"></span>
                            </div>
                            <div class="mt-3 flex items-center gap-2 text-[11px] text-slate-400">
                                <span>MX / SPF / DMARC / SMTP</span>
                                <span x-show="summary.emails_warning > 0" class="text-amber-400" x-text="`• ${summary.emails_warning} ${t('kpiWarning')}`"></span>
                            </div>
                        </div>

                        <!-- KPI 4: Tiketing -->
                        <div class="glass-card rounded-2xl p-5">
                            <div class="flex items-center justify-between mb-3">
                                <span class="text-xs font-medium text-slate-400" x-text="t('kpiActiveTickets')"></span>
                                <span class="text-[11px] text-emerald-400" x-text="`${summary.tickets_resolved} ${t('kpiResolved')}`"></span>
                            </div>
                            <div class="flex items-baseline gap-2">
                                <span class="text-2xl font-bold text-white" x-text="summary.tickets_active"></span>
                                <span class="text-xs text-amber-400 font-medium" x-text="t('kpiActionNeeded')"></span>
                            </div>
                            <div class="mt-3 flex items-center gap-3 text-[11px] text-slate-400">
                                <span class="text-rose-300" x-text="`${summary.tickets_bug} ${t('kpiFixes')}`"></span>
                                <span>•</span>
                                <span class="text-indigo-300" x-text="`${summary.tickets_feature} ${t('kpiNewFeatures')}`"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Security Posture Quick Strip -->
                    <div @click="activeTab = 'security'" class="glass-card rounded-2xl p-4 cursor-pointer hover:border-indigo-500/40 transition flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0"
                                 :class="summary.security_active_events > 0 ? 'bg-rose-500/15 text-rose-400 border border-rose-500/30' : 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/30'">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg>
                            </div>
                            <div>
                                <div class="text-xs font-bold text-white" x-text="t('headerSecurity')"></div>
                                <div class="text-[11px] text-slate-400" x-text="`${t('secKpiScore')}: ${summary.security_avg_score}/100 • ${summary.security_active_events} ${t('alertsActive')}`"></div>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 text-[11px] font-semibold">
                            <span class="px-2.5 py-1 rounded-lg border"
                                  :class="summary.security_malware_alerts > 0 ? 'bg-rose-500/15 border-rose-500/30 text-rose-300' : 'bg-emerald-500/15 border-emerald-500/30 text-emerald-300'"
                                  x-text="`${t('secKpiMalware')}: ${summary.security_malware_alerts > 0 ? summary.security_malware_alerts + ' ' + t('secAlerts') : t('secClean')}`"></span>
                            <span class="px-2.5 py-1 rounded-lg border"
                                  :class="summary.security_ddos_alerts > 0 ? 'bg-orange-500/15 border-orange-500/30 text-orange-300' : 'bg-emerald-500/15 border-emerald-500/30 text-emerald-300'"
                                  x-text="`${t('secKpiDdos')}: ${summary.security_ddos_alerts > 0 ? summary.security_ddos_alerts + ' ' + t('secAlerts') : t('kpiStable')}`"></span>
                            <span class="px-2.5 py-1 rounded-lg border"
                                  :class="summary.security_xss_alerts > 0 ? 'bg-purple-500/15 border-purple-500/30 text-purple-300' : 'bg-emerald-500/15 border-emerald-500/30 text-emerald-300'"
                                  x-text="`${t('secKpiXss')}: ${summary.security_xss_alerts > 0 ? summary.security_xss_alerts + ' ' + t('secAlerts') : t('secProtected')}`"></span>
                        </div>
                    </div>

                    <!-- Chart + Active Incidents -->
                    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
                        <!-- Response Time Chart -->
                        <div class="xl:col-span-2 glass-card rounded-2xl p-5 flex flex-col">
                            <div class="flex items-center justify-between mb-4">
                                <div>
                                    <h3 class="text-sm font-semibold text-white" x-text="t('chartTitle')"></h3>
                                    <p class="text-xs text-slate-400" x-text="t('chartSubtitle')"></p>
                                </div>
                                <button @click="activeTab = 'monitors'" class="text-xs text-indigo-400 hover:text-indigo-300" x-text="t('viewAll')"></button>
                            </div>
                            <div class="h-60 relative">
                                <canvas id="responseChart"></canvas>
                            </div>
                        </div>

                        <!-- Active Incidents / Alerts -->
                        <div class="glass-card rounded-2xl p-5 flex flex-col">
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="text-sm font-semibold text-white" x-text="t('alertsTitle')"></h3>
                                <span class="text-xs px-2 py-0.5 rounded-full"
                                      :class="incidentItems.length > 0 ? 'bg-rose-500/20 text-rose-300' : 'bg-emerald-500/20 text-emerald-300'"
                                      x-text="incidentItems.length > 0 ? `${incidentItems.length} ${t('alertsActive')}` : t('alertsAllClear')"></span>
                            </div>
                            <div class="space-y-3 overflow-y-auto max-h-60 pr-1">
                                <template x-if="incidentItems.length === 0">
                                    <div class="text-center py-10 text-slate-500 text-xs" x-text="t('alertsEmpty')"></div>
                                </template>
                                <template x-for="inc in incidentItems" :key="inc.kind + '_' + inc.id">
                                    <div class="p-3 rounded-xl border bg-slate-900/70"
                                         :class="inc.severity === 'critical' ? 'border-rose-500/40' : 'border-amber-500/30'">
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="min-w-0">
                                                <div class="text-xs font-semibold text-white truncate" x-text="inc.title"></div>
                                                <div class="text-[11px] text-slate-400 font-mono-code truncate" x-text="inc.subtitle"></div>
                                            </div>
                                            <span class="text-[10px] uppercase font-bold px-1.5 py-0.5 rounded"
                                                  :class="inc.severity === 'critical' ? 'bg-rose-500/20 text-rose-300' : 'bg-amber-500/20 text-amber-300'"
                                                  x-text="inc.severity"></span>
                                        </div>
                                        <p class="text-[11px] text-slate-300 mt-1.5" x-text="inc.detail"></p>
                                        <div class="mt-2.5 flex justify-end">
                                            <button @click="inc.kind === 'monitor' ? createTicketFromMonitor(inc.raw) : createTicketFromEmail(inc.raw)"
                                                    class="text-[11px] font-medium text-indigo-300 hover:text-indigo-200 bg-indigo-500/15 hover:bg-indigo-500/25 px-2.5 py-1 rounded-lg transition"
                                                    x-text="t('createFixTicket')"></button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Tickets Preview -->
                    <div class="glass-card rounded-2xl p-5">
                        <div class="flex items-center justify-between mb-4">
                            <div>
                                <h3 class="text-sm font-semibold text-white" x-text="t('recentTicketsTitle')"></h3>
                                <p class="text-xs text-slate-400" x-text="t('recentTicketsSubtitle')"></p>
                            </div>
                            <button @click="activeTab = 'tickets'" class="text-xs text-indigo-400 hover:text-indigo-300" x-text="t('openTicketBoard')"></button>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="text-slate-400 border-b border-slate-800">
                                    <tr>
                                        <th class="pb-2.5 font-medium" x-text="t('thCode')"></th>
                                        <th class="pb-2.5 font-medium" x-text="t('thTicketTitle')"></th>
                                        <th class="pb-2.5 font-medium" x-text="t('thCategory')"></th>
                                        <th class="pb-2.5 font-medium" x-text="t('thPriority')"></th>
                                        <th class="pb-2.5 font-medium" x-text="t('thStatus')"></th>
                                        <th class="pb-2.5 font-medium" x-text="t('thAssignee')"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-800/70">
                                    <template x-for="tk in tickets.slice(0, 5)" :key="tk.id">
                                        <tr @click="openTicketDetail(tk.id)" class="hover:bg-slate-800/40 cursor-pointer transition">
                                            <td class="py-3 font-mono-code text-indigo-300" x-text="tk.ticket_code"></td>
                                            <td class="py-3 font-medium text-white">
                                                <div x-text="tk.title"></div>
                                                <div x-show="tk.monitor_name || tk.email_domain" class="text-[11px] text-slate-400 mt-0.5"
                                                     x-text="tk.monitor_name ? 'Web: ' + tk.monitor_name : 'Email: ' + tk.email_domain"></div>
                                            </td>
                                            <td class="py-3"><span class="px-2 py-0.5 rounded-md border text-[11px]" :class="categoryBadge(tk.category)" x-text="categoryLabel(tk.category)"></span></td>
                                            <td class="py-3"><span class="px-2 py-0.5 rounded-md border text-[11px] uppercase" :class="priorityBadge(tk.priority)" x-text="tk.priority"></span></td>
                                            <td class="py-3 text-slate-300" x-text="statusLabel(tk.status)"></td>
                                            <td class="py-3 text-slate-400" x-text="tk.assignee_name || t('unassigned')"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- ==================== TAB 2: WEBSITE & SUBDOMAIN ==================== -->
                <section x-show="activeTab === 'monitors'" class="space-y-5">
                    <!-- Controls -->
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <button @click="monitorFilter = 'all'" class="px-3 py-1.5 rounded-lg text-xs font-medium transition"
                                    :class="monitorFilter === 'all' ? 'bg-indigo-600 text-white' : 'bg-slate-800 text-slate-400 hover:text-white'"
                                    x-text="t('filterAll')"></button>
                            <button @click="monitorFilter = 'website'" class="px-3 py-1.5 rounded-lg text-xs font-medium transition"
                                    :class="monitorFilter === 'website' ? 'bg-indigo-600 text-white' : 'bg-slate-800 text-slate-400 hover:text-white'"
                                    x-text="t('filterPrimary')"></button>
                            <button @click="monitorFilter = 'subdomain'" class="px-3 py-1.5 rounded-lg text-xs font-medium transition"
                                    :class="monitorFilter === 'subdomain' ? 'bg-indigo-600 text-white' : 'bg-slate-800 text-slate-400 hover:text-white'"
                                    x-text="t('filterSubdomain')"></button>
                            <button @click="monitorFilter = 'issue'" class="px-3 py-1.5 rounded-lg text-xs font-medium transition"
                                    :class="monitorFilter === 'issue' ? 'bg-rose-600 text-white' : 'bg-slate-800 text-slate-400 hover:text-white'"
                                    x-text="t('filterIssues')"></button>
                            <input type="text" x-model="monitorSearch" :placeholder="t('searchMonitorPlaceholder')"
                                   class="px-3 py-1.5 rounded-lg bg-slate-900 border border-slate-700 text-xs text-white focus:outline-none focus:border-indigo-500 w-48">
                        </div>

                        <div class="flex items-center gap-2" x-show="canManageMonitors()">
                            <button @click="checkAllMonitors()" :disabled="checkingAllMonitors"
                                    class="px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-medium text-cyan-300 flex items-center gap-1.5 transition">
                                <svg class="w-3.5 h-3.5" :class="checkingAllMonitors ? 'animate-spin' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                                <span x-text="checkingAllMonitors ? t('checking') : t('checkAllLive')"></span>
                            </button>
                            <button @click="openMonitorModal()"
                                    class="px-3.5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white transition"
                                    x-text="t('addMonitorBtn')"></button>
                        </div>
                    </div>

                    <!-- Monitors Table -->
                    <div class="glass-card rounded-2xl overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-900/80 text-slate-400 border-b border-slate-800">
                                    <tr>
                                        <th class="px-4 py-3 font-medium" x-text="t('thWebSub')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thStatusHttp')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thResponse')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thSsl')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thUptime')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thLastChecked')"></th>
                                        <th class="px-4 py-3 font-medium text-right" x-text="t('thActions')"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-800/70">
                                    <template x-for="m in filteredMonitors" :key="m.id">
                                        <tr class="hover:bg-slate-800/35 transition">
                                            <td class="px-4 py-3.5">
                                                <div class="flex items-center gap-2">
                                                    <span x-show="m.type === 'subdomain'" class="text-slate-500 font-mono-code">↳</span>
                                                    <div>
                                                        <div class="flex items-center gap-2">
                                                            <span class="font-semibold text-white" x-text="m.name"></span>
                                                            <span class="text-[10px] px-1.5 py-0.5 rounded uppercase font-semibold"
                                                                  :class="m.type === 'website' ? 'bg-indigo-500/20 text-indigo-300' : 'bg-cyan-500/15 text-cyan-300'"
                                                                  x-text="m.type === 'website' ? t('badgePrimary') : t('badgeSubdomain')"></span>
                                                        </div>
                                                        <a :href="m.url" target="_blank" class="text-[11px] font-mono-code text-slate-400 hover:text-indigo-300" x-text="m.url"></a>
                                                        <div x-show="m.parent_name" class="text-[10px] text-slate-500" x-text="`${t('parentLabel')}: ${m.parent_name}`"></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3.5">
                                                <div class="flex items-center gap-2">
                                                    <span class="w-2.5 h-2.5 rounded-full"
                                                          :class="m.status === 'up' ? 'bg-emerald-500' : m.status === 'degraded' ? 'bg-amber-400' : m.status === 'down' ? 'bg-rose-500 status-dot-pulse' : 'bg-slate-500'"></span>
                                                    <span class="font-semibold uppercase"
                                                          :class="m.status === 'up' ? 'text-emerald-400' : m.status === 'degraded' ? 'text-amber-300' : m.status === 'down' ? 'text-rose-400' : 'text-slate-400'"
                                                          x-text="m.status"></span>
                                                    <span x-show="m.http_code" class="font-mono-code text-[11px] text-slate-400" x-text="`(${m.http_code})`"></span>
                                                </div>
                                                <div x-show="m.last_error" class="text-[11px] text-rose-300/90 mt-0.5 max-w-xs truncate" :title="m.last_error" x-text="m.last_error"></div>
                                            </td>
                                            <td class="px-4 py-3.5 font-mono-code">
                                                <span :class="m.response_time_ms > 2000 ? 'text-amber-300' : 'text-slate-200'"
                                                      x-text="m.response_time_ms !== null ? `${m.response_time_ms} ms` : '-'"></span>
                                            </td>
                                            <td class="px-4 py-3.5">
                                                <template x-if="m.ssl_valid == 1">
                                                    <div>
                                                        <span class="px-2 py-0.5 rounded text-[11px]"
                                                              :class="m.ssl_days_left < 14 ? 'bg-amber-500/20 text-amber-300' : 'bg-emerald-500/15 text-emerald-300'"
                                                              x-text="m.ssl_days_left !== null ? t('sslValidDays', { days: m.ssl_days_left }) : t('sslValid')"></span>
                                                        <div class="text-[10px] text-slate-500 mt-0.5" x-text="m.ssl_expiry_date || ''"></div>
                                                    </div>
                                                </template>
                                                <template x-if="m.ssl_valid != 1">
                                                    <span class="px-2 py-0.5 rounded bg-rose-500/15 text-rose-300 text-[11px]" x-text="t('sslInvalid')"></span>
                                                </template>
                                            </td>
                                            <td class="px-4 py-3.5 font-mono-code font-semibold"
                                                :class="m.uptime_pct >= 99 ? 'text-emerald-400' : m.uptime_pct >= 95 ? 'text-amber-300' : 'text-rose-400'"
                                                x-text="`${Number(m.uptime_pct).toFixed(2)}%`"></td>
                                            <td class="px-4 py-3.5 text-slate-400 font-mono-code text-[11px]" x-text="formatTime(m.last_checked_at)"></td>
                                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                                <div class="inline-flex items-center gap-1">
                                                    <button x-show="canManageMonitors()" @click="checkMonitor(m.id)" :disabled="checkingIds['m_'+m.id]"
                                                            class="px-2 py-1 rounded-lg bg-slate-800 hover:bg-cyan-500/20 text-cyan-300 transition">
                                                        <span x-text="checkingIds['m_'+m.id] ? '...' : t('btnCheck')"></span>
                                                    </button>
                                                    <button @click="openMonitorLogs(m)"
                                                            class="px-2 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 transition" x-text="t('btnLog')"></button>
                                                    <button @click="createTicketFromMonitor(m)"
                                                            class="px-2 py-1 rounded-lg bg-indigo-500/15 hover:bg-indigo-500/30 text-indigo-300 transition" x-text="t('btnTicket')"></button>
                                                    <button x-show="canManageMonitors()" @click="openMonitorModal(m)"
                                                            class="px-2 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 transition" x-text="t('btnEdit')"></button>
                                                    <button x-show="isAdmin()" @click="deleteMonitor(m)"
                                                            class="px-2 py-1 rounded-lg bg-rose-500/10 hover:bg-rose-500/25 text-rose-300 transition" x-text="t('btnDelete')"></button>
                                                </div>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- ==================== TAB 3: EMAIL MONITORING ==================== -->
                <section x-show="activeTab === 'emails'" class="space-y-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-xs text-slate-400" x-text="t('emailsSubtitle')"></p>
                        <div class="flex items-center gap-2" x-show="canManageMonitors()">
                            <button @click="checkAllEmails()" :disabled="checkingAllEmails"
                                    class="px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-medium text-cyan-300 transition">
                                <span x-text="checkingAllEmails ? t('checkingEmails') : t('checkAllEmails')"></span>
                            </button>
                            <button @click="openEmailModal()"
                                    class="px-3.5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white transition"
                                    x-text="t('addEmailBtn')"></button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                        <template x-for="em in emails" :key="em.id">
                            <div class="glass-card rounded-2xl p-5 flex flex-col justify-between gap-4">
                                <div>
                                    <!-- Header -->
                                    <div class="flex items-start justify-between gap-3">
                                        <div>
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="w-2.5 h-2.5 rounded-full"
                                                      :class="em.status === 'healthy' ? 'bg-emerald-500' : em.status === 'warning' ? 'bg-amber-400' : 'bg-rose-500 status-dot-pulse'"></span>
                                                <h4 class="text-sm font-bold text-white font-mono-code" x-text="em.email_address || em.domain"></h4>
                                                <span x-show="em.email_address" class="text-[10px] px-1.5 py-0.5 rounded bg-indigo-500/20 text-indigo-300 font-semibold">WEBMAIL</span>
                                            </div>
                                            <p class="text-xs text-slate-400 mt-0.5 font-mono-code" x-text="`Host: ${em.mail_host} (${em.domain})`"></p>
                                        </div>
                                        <div class="text-right">
                                            <div class="text-lg font-bold font-mono-code"
                                                 :class="em.deliverability_score >= 80 ? 'text-emerald-400' : em.deliverability_score >= 50 ? 'text-amber-300' : 'text-rose-400'"
                                                 x-text="`${em.deliverability_score}/100`"></div>
                                            <div class="text-[10px] text-slate-400 uppercase" x-text="t('deliverability')"></div>
                                        </div>
                                    </div>

                                    <!-- DNS Records -->
                                    <div class="mt-4 grid grid-cols-3 gap-2">
                                        <div class="p-2.5 rounded-xl bg-slate-900/80 border" :class="em.mx_status ? 'border-emerald-500/30' : 'border-rose-500/30'">
                                            <div class="text-[10px] text-slate-400" x-text="t('dnsMx')"></div>
                                            <div class="text-xs font-bold mt-0.5" :class="em.mx_status ? 'text-emerald-400' : 'text-rose-400'" x-text="em.mx_status ? t('detected') : t('missing')"></div>
                                        </div>
                                        <div class="p-2.5 rounded-xl bg-slate-900/80 border" :class="em.spf_status ? 'border-emerald-500/30' : 'border-amber-500/30'">
                                            <div class="text-[10px] text-slate-400" x-text="t('dnsSpf')"></div>
                                            <div class="text-xs font-bold mt-0.5" :class="em.spf_status ? 'text-emerald-400' : 'text-amber-300'" x-text="em.spf_status ? t('valid') : t('missing')"></div>
                                        </div>
                                        <div class="p-2.5 rounded-xl bg-slate-900/80 border" :class="em.dmarc_status ? 'border-emerald-500/30' : 'border-amber-500/30'">
                                            <div class="text-[10px] text-slate-400" x-text="t('dnsDmarc')"></div>
                                            <div class="text-xs font-bold mt-0.5" :class="em.dmarc_status ? 'text-emerald-400' : 'text-amber-300'" x-text="em.dmarc_status ? t('active') : t('missing')"></div>
                                        </div>
                                    </div>

                                    <!-- Ports & Webmail -->
                                    <div class="mt-3 flex flex-wrap items-center gap-2 text-[11px] font-mono-code">
                                        <span class="px-2.5 py-1 rounded-lg border"
                                              :class="em.smtp_open ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300' : 'bg-rose-500/10 border-rose-500/30 text-rose-300'"
                                              x-text="`SMTP:${em.smtp_port} ${em.smtp_open ? 'OPEN' : 'CLOSED'}${em.smtp_latency_ms ? ' ('+em.smtp_latency_ms+'ms)' : ''}`"></span>
                                        <span class="px-2.5 py-1 rounded-lg border"
                                              :class="em.imap_open ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300' : 'bg-slate-800 border-slate-700 text-slate-400'"
                                              x-text="`IMAP:${em.imap_port} ${em.imap_open ? 'OPEN' : 'CLOSED'}`"></span>
                                        <span class="px-2.5 py-1 rounded-lg border"
                                              :class="em.pop3_open ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300' : 'bg-slate-800 border-slate-700 text-slate-400'"
                                              x-text="`POP3:${em.pop3_port} ${em.pop3_open ? 'OPEN' : 'CLOSED'}`"></span>
                                        <span x-show="em.webmail_url" class="px-2.5 py-1 rounded-lg border"
                                              :class="em.webmail_status === 'up' ? 'bg-cyan-500/10 border-cyan-500/30 text-cyan-300' : em.webmail_status === 'down' ? 'bg-rose-500/10 border-rose-500/30 text-rose-300' : 'bg-slate-800 border-slate-700 text-slate-400'"
                                              x-text="`WEBMAIL ${(em.webmail_status || 'unknown').toUpperCase()}${em.webmail_latency_ms ? ' ('+em.webmail_latency_ms+'ms)' : ''}`"></span>
                                    </div>

                                    <!-- Record Preview -->
                                    <div class="mt-3 space-y-1 text-[11px] text-slate-400">
                                        <div x-show="em.spf_record" class="truncate font-mono-code" :title="em.spf_record" x-text="`SPF: ${em.spf_record}`"></div>
                                        <div x-show="em.dmarc_record" class="truncate font-mono-code" :title="em.dmarc_record" x-text="`DMARC: ${em.dmarc_record}`"></div>
                                        <div x-show="em.notes" class="text-slate-300 italic" x-text="em.notes"></div>
                                    </div>
                                </div>

                                <!-- Footer Actions -->
                                <div class="pt-3 border-t border-slate-800/80 flex items-center justify-between gap-2 text-xs">
                                    <span class="text-[11px] text-slate-500 font-mono-code" x-text="`${t('checkedPrefix')}: ${formatTime(em.last_checked_at)}`"></span>
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <a x-show="em.webmail_url" :href="em.webmail_url" target="_blank" rel="noopener noreferrer"
                                           class="px-2.5 py-1 rounded-lg bg-emerald-500/15 hover:bg-emerald-500/30 text-emerald-300 transition"
                                           x-text="t('btnOpenWebmail')"></a>
                                        <button x-show="canManageMonitors()" @click="checkEmail(em.id)" :disabled="checkingIds['e_'+em.id]"
                                                class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-cyan-500/20 text-cyan-300 transition"
                                                x-text="checkingIds['e_'+em.id] ? t('checking') : t('btnCheckLive')"></button>
                                        <button @click="createTicketFromEmail(em)"
                                                class="px-2.5 py-1 rounded-lg bg-indigo-500/15 hover:bg-indigo-500/30 text-indigo-300 transition" x-text="t('btnTicket')"></button>
                                        <button x-show="canManageMonitors()" @click="openEmailModal(em)"
                                                class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 transition" x-text="t('btnEdit')"></button>
                                        <button x-show="isAdmin()" @click="deleteEmail(em)"
                                                class="px-2.5 py-1 rounded-lg bg-rose-500/10 hover:bg-rose-500/25 text-rose-300 transition" x-text="t('btnDelete')"></button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </section>

                <!-- ==================== TAB 3B: SECURITY (VIRUS / DDOS / XSS) ==================== -->
                <section x-show="activeTab === 'security'" class="space-y-6">
                    <!-- Header Bar -->
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-xs text-slate-400" x-text="t('secSubtitle')"></p>
                        <div class="flex items-center gap-2" x-show="canManageMonitors()">
                            <button @click="scanAllSecurity()" :disabled="scanningAllSecurity"
                                    class="px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-medium text-cyan-300 flex items-center gap-1.5 transition">
                                <svg class="w-3.5 h-3.5" :class="scanningAllSecurity ? 'animate-spin' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg>
                                <span x-text="scanningAllSecurity ? t('secScanning') : t('secScanAllBtn')"></span>
                            </button>
                            <button @click="openSecurityModal()"
                                    class="px-3.5 py-2 rounded-lg bg-rose-600 hover:bg-rose-500 text-xs font-semibold text-white transition"
                                    x-text="t('secLogEventBtn')"></button>
                        </div>
                    </div>

                    <!-- 4 Security KPI Cards -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                        <div class="glass-card rounded-2xl p-5">
                            <div class="text-xs font-medium text-slate-400 mb-2" x-text="t('secKpiScore')"></div>
                            <div class="flex items-baseline gap-2">
                                <span class="text-2xl font-bold font-mono-code"
                                      :class="summary.security_avg_score >= 80 ? 'text-emerald-400' : summary.security_avg_score >= 55 ? 'text-amber-300' : 'text-rose-400'"
                                      x-text="`${summary.security_avg_score}/100`"></span>
                            </div>
                            <div class="mt-3 w-full h-1.5 rounded-full bg-slate-800 overflow-hidden">
                                <div class="h-full rounded-full"
                                     :class="summary.security_avg_score >= 80 ? 'bg-emerald-400' : summary.security_avg_score >= 55 ? 'bg-amber-400' : 'bg-rose-500'"
                                     :style="`width: ${summary.security_avg_score}%`"></div>
                            </div>
                        </div>

                        <div class="glass-card rounded-2xl p-5">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-xs font-medium text-slate-400" x-text="t('secKpiMalware')"></span>
                                <span class="w-2.5 h-2.5 rounded-full" :class="summary.security_malware_alerts > 0 ? 'bg-rose-500 status-dot-pulse' : 'bg-emerald-500'"></span>
                            </div>
                            <div class="text-2xl font-bold" :class="summary.security_malware_alerts > 0 ? 'text-rose-400' : 'text-emerald-400'"
                                 x-text="summary.security_malware_alerts > 0 ? `${summary.security_malware_alerts} ${t('secAlerts')}` : t('secClean')"></div>
                            <div class="mt-2 text-[11px] text-slate-400">JS / Iframe / Webshell / Miner</div>
                        </div>

                        <div class="glass-card rounded-2xl p-5">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-xs font-medium text-slate-400" x-text="t('secKpiDdos')"></span>
                                <span class="w-2.5 h-2.5 rounded-full" :class="summary.security_ddos_alerts > 0 ? 'bg-orange-500 status-dot-pulse' : 'bg-emerald-500'"></span>
                            </div>
                            <div class="text-2xl font-bold" :class="summary.security_ddos_alerts > 0 ? 'text-orange-400' : 'text-emerald-400'"
                                 x-text="summary.security_ddos_alerts > 0 ? `${summary.security_ddos_alerts} ${t('secAlerts')}` : t('kpiStable')"></div>
                            <div class="mt-2 text-[11px] text-slate-400">WAF / Layer-7 Flood / Rate-Limit</div>
                        </div>

                        <div class="glass-card rounded-2xl p-5">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-xs font-medium text-slate-400" x-text="t('secKpiXss')"></span>
                                <span class="w-2.5 h-2.5 rounded-full" :class="summary.security_xss_alerts > 0 ? 'bg-purple-400 status-dot-pulse' : 'bg-emerald-500'"></span>
                            </div>
                            <div class="text-2xl font-bold" :class="summary.security_xss_alerts > 0 ? 'text-purple-300' : 'text-emerald-400'"
                                 x-text="summary.security_xss_alerts > 0 ? `${summary.security_xss_alerts} ${t('secAlerts')}` : t('secProtected')"></div>
                            <div class="mt-2 text-[11px] text-slate-400">CSP / HSTS / X-Frame / NoSniff</div>
                        </div>
                    </div>

                    <!-- Security Audit Table per Website/Subdomain -->
                    <div class="glass-card rounded-2xl overflow-hidden">
                        <div class="px-5 py-3.5 border-b border-slate-800 flex items-center justify-between">
                            <h3 class="text-sm font-semibold text-white" x-text="t('secAuditTitle')"></h3>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-900/80 text-slate-400 border-b border-slate-800">
                                    <tr>
                                        <th class="px-4 py-3 font-medium" x-text="t('thTarget')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thSecScore')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thMalware')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thDdosWaf')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thXssHeaders')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thLastScan')"></th>
                                        <th class="px-4 py-3 font-medium text-right" x-text="t('thActions')"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-800/70">
                                    <template x-for="sc in securityScans" :key="sc.monitor_id">
                                        <tr class="hover:bg-slate-800/35 transition">
                                            <td class="px-4 py-3.5">
                                                <div class="font-semibold text-white" x-text="sc.monitor_name"></div>
                                                <div class="text-[11px] font-mono-code text-slate-400" x-text="sc.monitor_url"></div>
                                            </td>
                                            <td class="px-4 py-3.5 font-mono-code font-bold"
                                                :class="sc.security_score >= 80 ? 'text-emerald-400' : sc.security_score >= 55 ? 'text-amber-300' : 'text-rose-400'"
                                                x-text="`${sc.security_score}/100`"></td>
                                            <td class="px-4 py-3.5">
                                                <span class="px-2 py-0.5 rounded text-[11px] uppercase font-semibold"
                                                      :class="sc.malware_status === 'clean' ? 'bg-emerald-500/15 text-emerald-300' : sc.malware_status === 'suspicious' ? 'bg-amber-500/20 text-amber-300' : 'bg-rose-500/20 text-rose-300'"
                                                      x-text="sc.malware_status"></span>
                                                <div x-show="sc.malware_findings_parsed?.length" class="text-[10px] text-rose-300 mt-1 max-w-[200px] truncate"
                                                     :title="(sc.malware_findings_parsed || []).join(', ')"
                                                     x-text="(sc.malware_findings_parsed || []).join(', ')"></div>
                                            </td>
                                            <td class="px-4 py-3.5">
                                                <span class="px-2 py-0.5 rounded text-[11px] uppercase font-semibold"
                                                      :class="sc.ddos_status === 'normal' ? 'bg-emerald-500/15 text-emerald-300' : sc.ddos_status === 'elevated' ? 'bg-amber-500/20 text-amber-300' : 'bg-rose-500/20 text-rose-300'"
                                                      x-text="sc.ddos_status.replace('_', ' ')"></span>
                                                <div class="text-[10px] text-slate-400 mt-1 font-mono-code" x-text="`${sc.waf_detected} • ${sc.req_per_min} req/m`"></div>
                                            </td>
                                            <td class="px-4 py-3.5">
                                                <span class="px-2 py-0.5 rounded text-[11px] uppercase font-semibold"
                                                      :class="sc.xss_status === 'protected' ? 'bg-emerald-500/15 text-emerald-300' : sc.xss_status === 'partial' ? 'bg-amber-500/20 text-amber-300' : 'bg-rose-500/20 text-rose-300'"
                                                      x-text="`${sc.xss_status} (${sc.xss_headers_score}%)`"></span>
                                                <div x-show="sc.missing_headers_parsed?.length" class="text-[10px] text-amber-300/90 mt-1 max-w-[200px] truncate"
                                                     :title="'Missing: ' + (sc.missing_headers_parsed || []).join(', ')"
                                                     x-text="'Missing: ' + (sc.missing_headers_parsed || []).join(', ')"></div>
                                            </td>
                                            <td class="px-4 py-3.5 text-slate-400 font-mono-code text-[11px]" x-text="formatTime(sc.last_scanned_at)"></td>
                                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                                <button x-show="canManageMonitors()" @click="scanSecurity(sc.monitor_id)" :disabled="checkingIds['s_'+sc.monitor_id]"
                                                        class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-cyan-500/20 text-cyan-300 mr-1 transition"
                                                        x-text="checkingIds['s_'+sc.monitor_id] ? '...' : t('btnScan')"></button>
                                                <button @click="createTicketFromSecurityScan(sc)"
                                                        class="px-2.5 py-1 rounded-lg bg-indigo-500/15 hover:bg-indigo-500/30 text-indigo-300 transition"
                                                        x-text="t('btnTicket')"></button>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Threat & Attack Log -->
                    <div class="glass-card rounded-2xl overflow-hidden">
                        <div class="px-5 py-3.5 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-sm font-semibold text-white" x-text="t('secEventsTitle')"></h3>
                            <div class="flex flex-wrap items-center gap-1.5 text-xs">
                                <button @click="securityFilter = 'all'" class="px-2.5 py-1 rounded-lg transition"
                                        :class="securityFilter === 'all' ? 'bg-indigo-600 text-white' : 'bg-slate-800 text-slate-400'" x-text="t('secFilterAll')"></button>
                                <button @click="securityFilter = 'malware'" class="px-2.5 py-1 rounded-lg transition"
                                        :class="securityFilter === 'malware' ? 'bg-rose-600 text-white' : 'bg-slate-800 text-slate-400'" x-text="t('secFilterMalware')"></button>
                                <button @click="securityFilter = 'ddos'" class="px-2.5 py-1 rounded-lg transition"
                                        :class="securityFilter === 'ddos' ? 'bg-orange-600 text-white' : 'bg-slate-800 text-slate-400'" x-text="t('secFilterDdos')"></button>
                                <button @click="securityFilter = 'xss'" class="px-2.5 py-1 rounded-lg transition"
                                        :class="securityFilter === 'xss' ? 'bg-purple-600 text-white' : 'bg-slate-800 text-slate-400'" x-text="t('secFilterXss')"></button>
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-900/80 text-slate-400 border-b border-slate-800">
                                    <tr>
                                        <th class="px-4 py-3 font-medium" x-text="t('thThreatType')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thSourceEndpoint')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thPayload')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thActionTaken')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thStatus')"></th>
                                        <th class="px-4 py-3 font-medium text-right" x-text="t('thActions')"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-800/70">
                                    <template x-for="ev in filteredSecurityEvents" :key="ev.id">
                                        <tr class="hover:bg-slate-800/35 transition">
                                            <td class="px-4 py-3 whitespace-nowrap">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="px-2 py-0.5 rounded border text-[10px] uppercase font-bold" :class="threatBadge(ev.threat_type)" x-text="ev.threat_type"></span>
                                                    <span class="px-1.5 py-0.5 rounded border text-[10px] uppercase" :class="priorityBadge(ev.severity)" x-text="ev.severity"></span>
                                                </div>
                                                <div class="text-[10px] text-slate-500 font-mono-code mt-1" x-text="formatTime(ev.detected_at)"></div>
                                            </td>
                                            <td class="px-4 py-3">
                                                <div class="font-semibold text-white" x-text="ev.monitor_name || t('general')"></div>
                                                <div class="text-[11px] font-mono-code text-cyan-300" x-text="ev.source_ip || '-'"></div>
                                                <div class="text-[10px] font-mono-code text-slate-400 max-w-[180px] truncate" :title="ev.endpoint" x-text="ev.endpoint"></div>
                                            </td>
                                            <td class="px-4 py-3 text-slate-300 max-w-sm" x-text="ev.payload_summary"></td>
                                            <td class="px-4 py-3 uppercase font-mono-code text-[11px] text-slate-300" x-text="ev.action_taken"></td>
                                            <td class="px-4 py-3">
                                                <span class="px-2 py-0.5 rounded text-[11px] uppercase font-semibold"
                                                      :class="ev.status === 'active' ? 'bg-rose-500/20 text-rose-300' : ev.status === 'mitigated' ? 'bg-amber-500/20 text-amber-300' : 'bg-emerald-500/15 text-emerald-300'"
                                                      x-text="ev.status"></span>
                                            </td>
                                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                                <div class="inline-flex items-center gap-1">
                                                    <button x-show="canManageMonitors() && ev.status === 'active'" @click="updateSecurityEventStatus(ev.id, 'mitigated')"
                                                            class="px-2 py-1 rounded-lg bg-amber-500/15 hover:bg-amber-500/30 text-amber-300 transition" x-text="t('btnMitigate')"></button>
                                                    <button x-show="canManageMonitors() && ev.status !== 'resolved'" @click="updateSecurityEventStatus(ev.id, 'resolved')"
                                                            class="px-2 py-1 rounded-lg bg-emerald-500/15 hover:bg-emerald-500/30 text-emerald-300 transition" x-text="t('btnResolve')"></button>
                                                    <button @click="createTicketFromSecurityEvent(ev)"
                                                            class="px-2 py-1 rounded-lg bg-indigo-500/15 hover:bg-indigo-500/30 text-indigo-300 transition" x-text="t('btnTicket')"></button>
                                                    <button x-show="isAdmin()" @click="deleteSecurityEvent(ev)"
                                                            class="px-2 py-1 rounded-lg bg-rose-500/10 hover:bg-rose-500/25 text-rose-300 transition" x-text="t('btnDelete')"></button>
                                                </div>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- ==================== TAB 4: TICKETING ==================== -->
                <section x-show="activeTab === 'tickets'" class="space-y-5">
                    <!-- Toolbar -->
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <select x-model="ticketCatFilter" class="px-3 py-1.5 rounded-lg bg-slate-900 border border-slate-700 text-xs text-slate-200">
                                <option value="all" x-text="t('allCategories')"></option>
                                <option value="bug" x-text="t('catBug')"></option>
                                <option value="feature" x-text="t('catFeature')"></option>
                                <option value="downtime" x-text="t('catDowntime')"></option>
                                <option value="email_issue" x-text="t('catEmail')"></option>
                                <option value="maintenance" x-text="t('catMaintenance')"></option>
                            </select>
                            <select x-model="ticketPrioFilter" class="px-3 py-1.5 rounded-lg bg-slate-900 border border-slate-700 text-xs text-slate-200">
                                <option value="all" x-text="t('allPriorities')"></option>
                                <option value="critical">Critical</option>
                                <option value="high">High</option>
                                <option value="medium">Medium</option>
                                <option value="low">Low</option>
                            </select>
                            <input type="text" x-model="ticketSearch" :placeholder="t('searchTicketPlaceholder')"
                                   class="px-3 py-1.5 rounded-lg bg-slate-900 border border-slate-700 text-xs text-white focus:outline-none focus:border-indigo-500 w-52">
                        </div>

                        <div class="flex items-center gap-2">
                            <div class="inline-flex rounded-lg bg-slate-900 border border-slate-700 p-0.5 text-xs">
                                <button @click="ticketView = 'kanban'" class="px-3 py-1 rounded-md transition"
                                        :class="ticketView === 'kanban' ? 'bg-indigo-600 text-white font-medium' : 'text-slate-400'"
                                        x-text="t('viewKanban')"></button>
                                <button @click="ticketView = 'list'" class="px-3 py-1 rounded-md transition"
                                        :class="ticketView === 'list' ? 'bg-indigo-600 text-white font-medium' : 'text-slate-400'"
                                        x-text="t('viewList')"></button>
                            </div>
                            <button @click="openTicketModal()"
                                    class="px-3.5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white transition"
                                    x-text="t('createTicketBtn')"></button>
                        </div>
                    </div>

                    <!-- KANBAN VIEW -->
                    <div x-show="ticketView === 'kanban'" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                        <template x-for="col in [
                            { key: 'open', labelKey: 'colOpen', dot: 'bg-slate-400' },
                            { key: 'in_progress', labelKey: 'colInProgress', dot: 'bg-sky-400' },
                            { key: 'review', labelKey: 'colReview', dot: 'bg-amber-400' },
                            { key: 'resolved', labelKey: 'colResolved', dot: 'bg-emerald-400' }
                        ]" :key="col.key">
                            <div class="bg-slate-900/60 border border-slate-800/80 rounded-2xl p-3.5 kanban-col flex flex-col">
                                <div class="flex items-center justify-between mb-3 px-1">
                                    <div class="flex items-center gap-2">
                                        <span class="w-2 h-2 rounded-full" :class="col.dot"></span>
                                        <h4 class="text-xs font-bold text-slate-200 uppercase tracking-wider" x-text="t(col.labelKey)"></h4>
                                    </div>
                                    <span class="text-[11px] px-2 py-0.5 rounded-full bg-slate-800 text-slate-400 font-mono-code"
                                          x-text="ticketsByStatus(col.key).length"></span>
                                </div>

                                <div class="space-y-3 flex-1">
                                    <template x-for="tk in ticketsByStatus(col.key)" :key="tk.id">
                                        <div @click="openTicketDetail(tk.id)"
                                             class="glass-card rounded-xl p-3.5 cursor-pointer hover:border-indigo-500/40 transition group">
                                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                                <span class="text-[11px] font-mono-code text-indigo-300 font-semibold" x-text="tk.ticket_code"></span>
                                                <span class="text-[10px] px-1.5 py-0.5 rounded border uppercase font-semibold"
                                                      :class="priorityBadge(tk.priority)" x-text="tk.priority"></span>
                                            </div>
                                            <h5 class="text-xs font-semibold text-white group-hover:text-indigo-200 leading-snug" x-text="tk.title"></h5>
                                            <div class="mt-2 flex flex-wrap gap-1.5">
                                                <span class="text-[10px] px-2 py-0.5 rounded-md border" :class="categoryBadge(tk.category)" x-text="categoryLabel(tk.category)"></span>
                                                <span x-show="tk.monitor_name" class="text-[10px] px-2 py-0.5 rounded-md bg-slate-800 text-slate-300 truncate max-w-[140px]" x-text="tk.monitor_name"></span>
                                                <span x-show="tk.email_domain" class="text-[10px] px-2 py-0.5 rounded-md bg-slate-800 text-amber-300 truncate max-w-[140px]" x-text="tk.email_domain"></span>
                                            </div>
                                            <div class="mt-3 pt-2.5 border-t border-slate-800/80 flex items-center justify-between text-[11px] text-slate-400">
                                                <div class="flex items-center gap-1.5 truncate">
                                                    <span class="w-5 h-5 rounded-full text-[9px] font-bold text-white flex items-center justify-center shrink-0"
                                                          :style="`background-color: ${tk.assignee_color || '#475569'}`"
                                                          x-text="tk.assignee_name ? initials(tk.assignee_name) : '?'"></span>
                                                    <span class="truncate" x-text="tk.assignee_name ? tk.assignee_name.split(' ')[0] : t('unassigned')"></span>
                                                </div>
                                                <span x-text="`💬 ${tk.comment_count || 0}`"></span>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- LIST VIEW -->
                    <div x-show="ticketView === 'list'" class="glass-card rounded-2xl overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-900/80 text-slate-400 border-b border-slate-800">
                                    <tr>
                                        <th class="px-4 py-3 font-medium" x-text="t('thCode')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thTitleAndAsset')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thCategory')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thPriority')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thStatus')"></th>
                                        <th class="px-4 py-3 font-medium" x-text="t('thAssignee')"></th>
                                        <th class="px-4 py-3 font-medium text-right" x-text="t('thActions')"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-800/70">
                                    <template x-for="tk in filteredTickets" :key="tk.id">
                                        <tr class="hover:bg-slate-800/35 transition">
                                            <td class="px-4 py-3 font-mono-code text-indigo-300" x-text="tk.ticket_code"></td>
                                            <td class="px-4 py-3 cursor-pointer" @click="openTicketDetail(tk.id)">
                                                <div class="font-semibold text-white hover:text-indigo-300" x-text="tk.title"></div>
                                                <div class="text-[11px] text-slate-400 mt-0.5"
                                                     x-text="tk.monitor_name ? 'Monitor: ' + tk.monitor_name : tk.email_domain ? 'Email: ' + tk.email_domain : t('general')"></div>
                                            </td>
                                            <td class="px-4 py-3"><span class="px-2 py-0.5 rounded border text-[11px]" :class="categoryBadge(tk.category)" x-text="categoryLabel(tk.category)"></span></td>
                                            <td class="px-4 py-3"><span class="px-2 py-0.5 rounded border text-[11px] uppercase" :class="priorityBadge(tk.priority)" x-text="tk.priority"></span></td>
                                            <td class="px-4 py-3">
                                                <template x-if="canManageMonitors()">
                                                    <select :value="tk.status" @change="updateTicketStatus(tk.id, $event.target.value)"
                                                            class="bg-slate-900 border border-slate-700 rounded-lg px-2 py-1 text-[11px] text-slate-200">
                                                        <option value="open" x-text="t('stOpen')"></option>
                                                        <option value="in_progress" x-text="t('stInProgress')"></option>
                                                        <option value="review" x-text="t('stReview')"></option>
                                                        <option value="resolved" x-text="t('stResolved')"></option>
                                                        <option value="closed" x-text="t('stClosed')"></option>
                                                    </select>
                                                </template>
                                                <template x-if="!canManageMonitors()">
                                                    <span x-text="statusLabel(tk.status)"></span>
                                                </template>
                                            </td>
                                            <td class="px-4 py-3 text-slate-300" x-text="tk.assignee_name || '-'"></td>
                                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                                <button @click="openTicketDetail(tk.id)" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 mr-1" x-text="t('btnDetail')"></button>
                                                <button @click="openTicketModal(tk)" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-indigo-300 mr-1" x-text="t('btnEdit')"></button>
                                                <button x-show="isAdmin()" @click="deleteTicket(tk)" class="px-2.5 py-1 rounded-lg bg-rose-500/10 hover:bg-rose-500/25 text-rose-300" x-text="t('btnDelete')"></button>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- ==================== TAB 5: USERS (ADMIN ONLY) ==================== -->
                <section x-show="activeTab === 'users' && isAdmin()" class="space-y-5">
                    <div class="flex items-center justify-between">
                        <p class="text-xs text-slate-400" x-text="t('usersSubtitle')"></p>
                        <button @click="openUserModal()" class="px-3.5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white"
                                x-text="t('addUserBtn')"></button>
                    </div>

                    <div class="glass-card rounded-2xl overflow-hidden">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-900/80 text-slate-400 border-b border-slate-800">
                                <tr>
                                    <th class="px-4 py-3 font-medium" x-text="t('thUser')"></th>
                                    <th class="px-4 py-3 font-medium" x-text="t('thEmail')"></th>
                                    <th class="px-4 py-3 font-medium" x-text="t('thRole')"></th>
                                    <th class="px-4 py-3 font-medium text-right" x-text="t('thActions')"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/70">
                                <template x-for="u in users" :key="u.id">
                                    <tr class="hover:bg-slate-800/35">
                                        <td class="px-4 py-3 flex items-center gap-3">
                                            <span class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold text-white"
                                                  :style="`background-color: ${u.avatar_color}`" x-text="initials(u.name)"></span>
                                            <span class="font-semibold text-white" x-text="u.name"></span>
                                        </td>
                                        <td class="px-4 py-3 font-mono-code text-slate-300" x-text="u.email"></td>
                                        <td class="px-4 py-3">
                                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-medium"
                                                  :class="u.role === 'admin' ? 'bg-indigo-500/20 text-indigo-300' : u.role === 'developer' ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-300'"
                                                  x-text="roleLabel(u.role)"></span>
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            <button @click="openUserModal(u)" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 mr-1" x-text="t('btnEdit')"></button>
                                            <button x-show="u.id !== user.id" @click="deactivateUser(u)" class="px-2.5 py-1 rounded-lg bg-rose-500/10 hover:bg-rose-500/25 text-rose-300" x-text="t('btnDeactivate')"></button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </section>

            </main>
        </div>
    </div>

    <!-- ==================== MODAL: ADD/EDIT MONITOR ==================== -->
    <div x-show="monitorModal.open" x-cloak class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div @click.outside="monitorModal.open = false" class="glass-card rounded-2xl max-w-lg w-full p-6">
            <h3 class="text-base font-bold text-white mb-4" x-text="monitorModal.form.id ? t('modalEditMonitor') : t('modalAddMonitor')"></h3>
            <form @submit.prevent="saveMonitor" class="space-y-4 text-xs">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelType')"></label>
                        <select x-model="monitorModal.form.type" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                            <option value="website" x-text="t('filterPrimary')"></option>
                            <option value="subdomain" x-text="t('badgeSubdomain')"></option>
                        </select>
                    </div>
                    <div x-show="monitorModal.form.type === 'subdomain'">
                        <label class="block text-slate-400 mb-1" x-text="t('labelParentWeb')"></label>
                        <select x-model="monitorModal.form.parent_id" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                            <option value="" x-text="t('noParent')"></option>
                            <template x-for="pw in primaryWebsites" :key="pw.id">
                                <option :value="pw.id" x-text="pw.name"></option>
                            </template>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-slate-400 mb-1" x-text="t('labelServiceName')"></label>
                    <input type="text" x-model="monitorModal.form.name" required :placeholder="t('placeholderServiceName')"
                           class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                </div>
                <div>
                    <label class="block text-slate-400 mb-1" x-text="t('labelTargetUrl')"></label>
                    <input type="url" x-model="monitorModal.form.url" required placeholder="https://sub.domain.com"
                           class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white font-mono-code">
                </div>
                <div class="flex items-center justify-between gap-3">
                    <div class="w-40">
                        <label class="block text-slate-400 mb-1" x-text="t('labelInterval')"></label>
                        <input type="number" min="1" x-model="monitorModal.form.check_interval_min"
                               class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                    </div>
                    <label class="flex items-center gap-2 text-slate-300 mt-4 cursor-pointer">
                        <input type="checkbox" x-model="monitorModal.form.check_now" class="rounded bg-slate-900 border-slate-700 text-indigo-500">
                        <span x-text="t('checkNowMonitor')"></span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                    <button type="button" @click="monitorModal.open = false" class="px-4 py-2 rounded-lg bg-slate-800 text-slate-300" x-text="t('btnCancel')"></button>
                    <button type="submit" :disabled="monitorModal.saving" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white font-semibold">
                        <span x-text="monitorModal.saving ? t('btnSaving') : t('btnSave')"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ==================== MODAL: MONITOR LOGS ==================== -->
    <div x-show="logsModal.open" x-cloak class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div @click.outside="logsModal.open = false" class="glass-card rounded-2xl max-w-2xl w-full p-6 max-h-[85vh] flex flex-col">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h3 class="text-base font-bold text-white" x-text="`${t('logsModalTitle')}: ${logsModal.monitor?.name || ''}`"></h3>
                    <p class="text-xs text-slate-400 font-mono-code" x-text="logsModal.monitor?.url"></p>
                </div>
                <button @click="logsModal.open = false" class="text-slate-400 hover:text-white">✕</button>
            </div>
            <div class="overflow-y-auto flex-1">
                <table class="w-full text-left text-xs">
                    <thead class="text-slate-400 border-b border-slate-800">
                        <tr>
                            <th class="py-2" x-text="t('thTime')"></th>
                            <th class="py-2" x-text="t('thStatus')"></th>
                            <th class="py-2">HTTP</th>
                            <th class="py-2" x-text="t('thResponse')"></th>
                            <th class="py-2" x-text="t('thNotes')"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        <template x-for="l in logsModal.logs" :key="l.id">
                            <tr>
                                <td class="py-2 font-mono-code text-slate-400" x-text="l.checked_at"></td>
                                <td class="py-2 uppercase font-semibold" :class="l.status === 'up' ? 'text-emerald-400' : l.status === 'degraded' ? 'text-amber-300' : 'text-rose-400'" x-text="l.status"></td>
                                <td class="py-2 font-mono-code" x-text="l.http_code || '-'"></td>
                                <td class="py-2 font-mono-code" x-text="l.response_time_ms ? `${l.response_time_ms} ms` : '-'"></td>
                                <td class="py-2 text-rose-300" x-text="l.error_message || '-'"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ==================== MODAL: ADD/EDIT EMAIL MONITOR ==================== -->
    <div x-show="emailModal.open" x-cloak class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div @click.outside="emailModal.open = false" class="glass-card rounded-2xl max-w-lg w-full p-6">
            <h3 class="text-base font-bold text-white mb-4" x-text="emailModal.form.id ? t('modalEditEmail') : t('modalAddEmail')"></h3>
            <form @submit.prevent="saveEmail" class="space-y-4 text-xs">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelEmailAccount')"></label>
                        <input type="text" x-model="emailModal.form.email_address" placeholder="admin@salisdev.com"
                               class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white font-mono-code">
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelWebmailUrl')"></label>
                        <input type="url" x-model="emailModal.form.webmail_url" placeholder="https://verona.sg.domainesia.com:2096"
                               class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white font-mono-code">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelEmailDomain')"></label>
                        <input type="text" x-model="emailModal.form.domain" required placeholder="salisdev.com"
                               class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white font-mono-code">
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelMailHost')"></label>
                        <input type="text" x-model="emailModal.form.mail_host" required placeholder="mail.salisdev.com"
                               class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white font-mono-code">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block text-slate-400 mb-1">SMTP Port</label>
                        <input type="number" x-model="emailModal.form.smtp_port" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white font-mono-code">
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1">IMAP Port</label>
                        <input type="number" x-model="emailModal.form.imap_port" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white font-mono-code">
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1">POP3 Port</label>
                        <input type="number" x-model="emailModal.form.pop3_port" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white font-mono-code">
                    </div>
                </div>
                <div>
                    <label class="block text-slate-400 mb-1" x-text="t('labelNotes')"></label>
                    <input type="text" x-model="emailModal.form.notes" :placeholder="t('placeholderEmailNotes')"
                           class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                </div>
                <label class="flex items-center gap-2 text-slate-300 cursor-pointer">
                    <input type="checkbox" x-model="emailModal.form.check_now" class="rounded bg-slate-900 border-slate-700 text-indigo-500">
                    <span x-text="t('checkNowEmail')"></span>
                </label>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                    <button type="button" @click="emailModal.open = false" class="px-4 py-2 rounded-lg bg-slate-800 text-slate-300" x-text="t('btnCancel')"></button>
                    <button type="submit" :disabled="emailModal.saving" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white font-semibold">
                        <span x-text="emailModal.saving ? t('btnSaving') : t('btnSave')"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ==================== MODAL: CREATE/EDIT TICKET ==================== -->
    <div x-show="ticketModal.open" x-cloak class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div @click.outside="ticketModal.open = false" class="glass-card rounded-2xl max-w-xl w-full p-6 max-h-[90vh] overflow-y-auto">
            <h3 class="text-base font-bold text-white mb-4" x-text="ticketModal.form.id ? t('modalEditTicket') : t('modalAddTicket')"></h3>
            <form @submit.prevent="saveTicket" class="space-y-4 text-xs">
                <div>
                    <label class="block text-slate-400 mb-1" x-text="t('labelTicketTitle')"></label>
                    <input type="text" x-model="ticketModal.form.title" required :placeholder="t('placeholderTicketTitle')"
                           class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('thCategory')"></label>
                        <select x-model="ticketModal.form.category" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                            <option value="bug" x-text="t('catBug')"></option>
                            <option value="feature" x-text="t('catFeature')"></option>
                            <option value="downtime" x-text="t('catDowntime')"></option>
                            <option value="email_issue" x-text="t('catEmail')"></option>
                            <option value="maintenance" x-text="t('catMaintenance')"></option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('thPriority')"></label>
                        <select x-model="ticketModal.form.priority" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                            <option value="low">Low</option>
                            <option value="medium">Medium</option>
                            <option value="high">High</option>
                            <option value="critical">Critical</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelRelatedMonitor')"></label>
                        <select x-model="ticketModal.form.related_monitor_id" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                            <option value="" x-text="t('noneOption')"></option>
                            <template x-for="m in monitors" :key="m.id">
                                <option :value="m.id" x-text="`${m.name} (${m.type})`"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelRelatedEmail')"></label>
                        <select x-model="ticketModal.form.related_email_id" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                            <option value="" x-text="t('noneOption')"></option>
                            <template x-for="em in emails" :key="em.id">
                                <option :value="em.id" x-text="em.domain"></option>
                            </template>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-3" x-show="canManageMonitors()">
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('thStatus')"></label>
                        <select x-model="ticketModal.form.status" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                            <option value="open" x-text="t('stOpen')"></option>
                            <option value="in_progress" x-text="t('stInProgress')"></option>
                            <option value="review" x-text="t('stReview')"></option>
                            <option value="resolved" x-text="t('stResolved')"></option>
                            <option value="closed" x-text="t('stClosed')"></option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelAssignedTo')"></label>
                        <select x-model="ticketModal.form.assigned_to" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                            <option value="" x-text="t('unassigned')"></option>
                            <template x-for="u in users" :key="u.id">
                                <option :value="u.id" x-text="u.name"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelDueDate')"></label>
                        <input type="date" x-model="ticketModal.form.due_date" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                    </div>
                </div>
                <div>
                    <label class="block text-slate-400 mb-1" x-text="t('labelDescription')"></label>
                    <textarea rows="4" x-model="ticketModal.form.description" required :placeholder="t('placeholderDescription')"
                              class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                    <button type="button" @click="ticketModal.open = false" class="px-4 py-2 rounded-lg bg-slate-800 text-slate-300" x-text="t('btnCancel')"></button>
                    <button type="submit" :disabled="ticketModal.saving" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white font-semibold">
                        <span x-text="ticketModal.saving ? t('btnSaving') : t('btnSaveTicket')"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ==================== MODAL: TICKET DETAIL & COMMENTS ==================== -->
    <div x-show="ticketDetail.open" x-cloak class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div @click.outside="ticketDetail.open = false" class="glass-card rounded-2xl max-w-2xl w-full p-6 max-h-[90vh] flex flex-col">
            <template x-if="ticketDetail.ticket">
                <div class="flex flex-col flex-1 min-h-0">
                    <div class="flex items-start justify-between gap-3 pb-4 border-b border-slate-800">
                        <div>
                            <div class="flex items-center gap-2 mb-1">
                                <span class="text-xs font-mono-code text-indigo-300 font-bold" x-text="ticketDetail.ticket.ticket_code"></span>
                                <span class="text-[11px] px-2 py-0.5 rounded border" :class="categoryBadge(ticketDetail.ticket.category)" x-text="categoryLabel(ticketDetail.ticket.category)"></span>
                                <span class="text-[11px] px-2 py-0.5 rounded border uppercase" :class="priorityBadge(ticketDetail.ticket.priority)" x-text="ticketDetail.ticket.priority"></span>
                            </div>
                            <h3 class="text-base font-bold text-white" x-text="ticketDetail.ticket.title"></h3>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <a :href="whatsappTicketUrl(ticketDetail.ticket)" target="_blank" rel="noopener noreferrer"
                               class="px-2.5 py-1.5 rounded-lg bg-emerald-600/20 hover:bg-emerald-600/35 border border-emerald-500/40 text-emerald-300 text-xs font-medium flex items-center gap-1.5 transition">
                                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><path d="M12.031 2C6.51 2 2.02 6.49 2.02 12.01c0 1.76.46 3.48 1.33 4.99L2 22l5.14-1.35a9.97 9.97 0 004.89 1.28h.01c5.52 0 10.01-4.49 10.01-10.01 0-2.67-1.04-5.19-2.93-7.08A9.94 9.94 0 0012.03 2zm5.85 14.13c-.25.7-1.45 1.34-2.01 1.42-.51.08-1.17.11-1.89-.12-.44-.14-1-.33-1.72-.64-3.03-1.31-5.01-4.38-5.16-4.58-.15-.2-1.23-1.64-1.23-3.13 0-1.49.78-2.22 1.06-2.52.28-.3.61-.38.81-.38.2 0 .41.01.59.01.19.01.44-.07.69.53.25.61.86 2.1.94 2.25.08.15.13.33.03.53-.1.2-.15.33-.3.51-.15.18-.32.4-.46.54-.15.15-.31.31-.13.61.18.3.79 1.3 1.7 2.11 1.17 1.04 2.16 1.36 2.46 1.51.3.15.48.13.66-.08.18-.2.76-.88.96-1.19.2-.3.41-.25.69-.15.28.1 1.77.84 2.07.99.3.15.51.23.58.35.08.13.08.73-.17 1.43z"/></svg>
                                <span class="hidden sm:inline" x-text="t('waTicketShareBtn')"></span>
                            </a>
                            <button @click="ticketDetail.open = false" class="text-slate-400 hover:text-white p-1">✕</button>
                        </div>
                    </div>

                    <div class="overflow-y-auto flex-1 py-4 space-y-4 text-xs">
                        <!-- Meta & Quick Status -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 bg-slate-900/70 p-3 rounded-xl border border-slate-800">
                            <div>
                                <div class="text-slate-500 text-[10px] uppercase" x-text="t('thStatus')"></div>
                                <template x-if="canManageMonitors()">
                                    <select :value="ticketDetail.ticket.status" @change="updateTicketStatus(ticketDetail.ticket.id, $event.target.value)"
                                            class="mt-1 bg-slate-800 border border-slate-700 rounded px-2 py-1 text-xs text-white w-full">
                                        <option value="open" x-text="t('stOpen')"></option>
                                        <option value="in_progress" x-text="t('stInProgress')"></option>
                                        <option value="review" x-text="t('stReview')"></option>
                                        <option value="resolved" x-text="t('stResolved')"></option>
                                        <option value="closed" x-text="t('stClosed')"></option>
                                    </select>
                                </template>
                                <template x-if="!canManageMonitors()">
                                    <div class="font-semibold text-white mt-1" x-text="statusLabel(ticketDetail.ticket.status)"></div>
                                </template>
                            </div>
                            <div>
                                <div class="text-slate-500 text-[10px] uppercase" x-text="t('detailReporter')"></div>
                                <div class="text-slate-200 mt-1" x-text="ticketDetail.ticket.creator_name"></div>
                            </div>
                            <div>
                                <div class="text-slate-500 text-[10px] uppercase" x-text="t('detailAssignee')"></div>
                                <div class="text-slate-200 mt-1" x-text="ticketDetail.ticket.assignee_name || t('unassigned')"></div>
                            </div>
                            <div>
                                <div class="text-slate-500 text-[10px] uppercase" x-text="t('detailDueDate')"></div>
                                <div class="text-slate-200 mt-1 font-mono-code" x-text="ticketDetail.ticket.due_date || '-'"></div>
                            </div>
                        </div>

                        <!-- Related Asset -->
                        <div x-show="ticketDetail.ticket.monitor_name || ticketDetail.ticket.email_domain"
                             class="px-3 py-2 rounded-xl bg-indigo-500/10 border border-indigo-500/25 text-indigo-200 flex items-center gap-2">
                            <span class="font-semibold" x-text="`${t('detailRelatedAsset')}:`"></span>
                            <span x-show="ticketDetail.ticket.monitor_name" x-text="`${ticketDetail.ticket.monitor_name} (${ticketDetail.ticket.monitor_url})`"></span>
                            <span x-show="ticketDetail.ticket.email_domain" x-text="`Email: ${ticketDetail.ticket.email_domain}`"></span>
                        </div>

                        <!-- Description -->
                        <div>
                            <div class="text-slate-400 font-semibold mb-1.5" x-text="t('detailDescription')"></div>
                            <p class="text-slate-200 whitespace-pre-line bg-slate-900/60 p-3.5 rounded-xl border border-slate-800/80 leading-relaxed"
                               x-text="ticketDetail.ticket.description"></p>
                        </div>

                        <!-- Comments -->
                        <div>
                            <div class="text-slate-400 font-semibold mb-2" x-text="`${t('detailDiscussion')} (${ticketDetail.comments.length})`"></div>
                            <div class="space-y-2.5">
                                <template x-for="c in ticketDetail.comments" :key="c.id">
                                    <div class="p-3 rounded-xl bg-slate-900/70 border border-slate-800/80">
                                        <div class="flex items-center justify-between mb-1">
                                            <div class="flex items-center gap-2">
                                                <span class="w-5 h-5 rounded-full text-[9px] font-bold text-white flex items-center justify-center"
                                                      :style="`background-color: ${c.user_color}`" x-text="initials(c.user_name)"></span>
                                                <span class="font-semibold text-white" x-text="c.user_name"></span>
                                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-800 text-slate-400 uppercase" x-text="c.user_role"></span>
                                            </div>
                                            <span class="text-[10px] text-slate-500 font-mono-code" x-text="formatTime(c.created_at)"></span>
                                        </div>
                                        <p class="text-slate-300 pl-7 whitespace-pre-line" x-text="c.comment"></p>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Add Comment Form -->
                    <form @submit.prevent="postComment" class="pt-3 border-t border-slate-800 flex gap-2">
                        <input type="text" x-model="ticketDetail.newComment" required :placeholder="t('placeholderComment')"
                               class="flex-1 px-3.5 py-2 rounded-xl bg-slate-900 border border-slate-700 text-xs text-white focus:outline-none focus:border-indigo-500">
                        <button type="submit" :disabled="ticketDetail.posting"
                                class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white"
                                x-text="t('btnSend')"></button>
                    </form>
                </div>
            </template>
        </div>
    </div>

    <!-- ==================== MODAL: LOG SECURITY THREAT ==================== -->
    <div x-show="securityModal.open" x-cloak class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div @click.outside="securityModal.open = false" class="glass-card rounded-2xl max-w-lg w-full p-6">
            <h3 class="text-base font-bold text-white mb-4" x-text="t('modalLogThreat')"></h3>
            <form @submit.prevent="saveSecurityEvent" class="space-y-4 text-xs">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelThreatType')"></label>
                        <select x-model="securityModal.form.threat_type" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                            <option value="malware" x-text="t('secFilterMalware')"></option>
                            <option value="ddos" x-text="t('secFilterDdos')"></option>
                            <option value="xss" x-text="t('secFilterXss')"></option>
                            <option value="sqli">SQL Injection</option>
                            <option value="bruteforce">Brute Force</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelSeverity')"></label>
                        <select x-model="securityModal.form.severity" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                            <option value="critical">Critical</option>
                            <option value="high">High</option>
                            <option value="medium">Medium</option>
                            <option value="low">Low</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelRelatedMonitor')"></label>
                        <select x-model="securityModal.form.monitor_id" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                            <option value="" x-text="t('noneOption')"></option>
                            <template x-for="m in monitors" :key="m.id">
                                <option :value="m.id" x-text="m.name"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelActionTaken')"></label>
                        <select x-model="securityModal.form.action_taken" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                            <option value="blocked">Blocked</option>
                            <option value="mitigated">Mitigated</option>
                            <option value="quarantined">Quarantined</option>
                            <option value="flagged">Flagged</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelSourceIp')"></label>
                        <input type="text" x-model="securityModal.form.source_ip" placeholder="185.220.101.44"
                               class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white font-mono-code">
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelEndpoint')"></label>
                        <input type="text" x-model="securityModal.form.endpoint" placeholder="/login or /search?q=..."
                               class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white font-mono-code">
                    </div>
                </div>
                <div>
                    <label class="block text-slate-400 mb-1" x-text="t('labelPayloadSummary')"></label>
                    <textarea rows="3" x-model="securityModal.form.payload_summary" required :placeholder="t('placeholderPayload')"
                              class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                    <button type="button" @click="securityModal.open = false" class="px-4 py-2 rounded-lg bg-slate-800 text-slate-300" x-text="t('btnCancel')"></button>
                    <button type="submit" :disabled="securityModal.saving" class="px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-semibold" x-text="t('btnSave')"></button>
                </div>
            </form>
        </div>
    </div>

    <!-- ==================== MODAL: ADD/EDIT USER ==================== -->
    <div x-show="userModal.open" x-cloak class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div @click.outside="userModal.open = false" class="glass-card rounded-2xl max-w-md w-full p-6">
            <h3 class="text-base font-bold text-white mb-4" x-text="userModal.form.id ? t('modalEditUser') : t('modalAddUser')"></h3>
            <form @submit.prevent="saveUser" class="space-y-4 text-xs">
                <div>
                    <label class="block text-slate-400 mb-1" x-text="t('labelFullName')"></label>
                    <input type="text" x-model="userModal.form.name" required class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                </div>
                <div>
                    <label class="block text-slate-400 mb-1" x-text="t('emailLabel')"></label>
                    <input type="email" x-model="userModal.form.email" required class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('thRole')"></label>
                        <select x-model="userModal.form.role" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                            <option value="admin" x-text="t('roleAdmin')"></option>
                            <option value="developer" x-text="t('roleDev')"></option>
                            <option value="client" x-text="t('roleClient')"></option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1" x-text="t('labelAvatarColor')"></label>
                        <input type="color" x-model="userModal.form.avatar_color" class="w-full h-9 rounded-lg bg-slate-900 border border-slate-700 p-1">
                    </div>
                </div>
                <div>
                    <label class="block text-slate-400 mb-1" x-text="userModal.form.id ? t('labelNewPasswordOptional') : t('labelPasswordMin')"></label>
                    <input type="password" x-model="userModal.form.password" :required="!userModal.form.id"
                           class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-white">
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                    <button type="button" @click="userModal.open = false" class="px-4 py-2 rounded-lg bg-slate-800 text-slate-300" x-text="t('btnCancel')"></button>
                    <button type="submit" :disabled="userModal.saving" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white font-semibold" x-text="t('btnSave')"></button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/i18n.js"></script>
    <script src="assets/js/app.js"></script>
</body>
</html>
