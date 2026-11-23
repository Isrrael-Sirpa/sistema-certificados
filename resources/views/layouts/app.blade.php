<!DOCTYPE html>
<html lang="es" class="h-full bg-background">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ?? 'Sistema de Certificados' }} - Vicedecanato</title>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:ital,wght@0,600;0,700;1,400&display=swap" rel="stylesheet">


    <!-- Vite Assets / Tailwind -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @livewireStyles
    @stack('styles')
</head>
<body class="ft-app {{ request()->routeIs('templates.designer') ? 'ft-editor-page' : '' }} font-sans antialiased text-slate-800 bg-background flex flex-col lg:flex-row min-h-dvh"
      x-data="{
          sidebarOpen: false,
          isDesktop: window.matchMedia('(min-width: 1024px)').matches,
          openSidebar() {
              if (this.isDesktop) { return; }
              this.sidebarOpen = true;
              this.$nextTick(() => this.$refs.sidebarClose.focus());
          },
          closeSidebar(restoreFocus = true) {
              if (!this.sidebarOpen) { return; }
              this.sidebarOpen = false;
              if (restoreFocus && !this.isDesktop) {
                  this.$nextTick(() => this.$refs.sidebarToggle.focus());
              }
          },
          syncViewport() {
              this.isDesktop = window.matchMedia('(min-width: 1024px)').matches;
              if (this.isDesktop) { this.closeSidebar(false); }
          },
          trapSidebarFocus(event) {
              if (!this.sidebarOpen || this.isDesktop) { return; }
              const controls = [...this.$refs.sidebar.querySelectorAll('a[href], button:not([disabled]), [tabindex]')]
                  .filter(element => element.tabIndex >= 0 && element.getClientRects().length);
              const first = controls[0];
              const last = controls[controls.length - 1];
              if (event.shiftKey && document.activeElement === first) {
                  event.preventDefault();
                  last.focus();
              } else if (!event.shiftKey && document.activeElement === last) {
                  event.preventDefault();
                  first.focus();
              }
          }
      }"
      :class="{ 'overflow-hidden': sidebarOpen && !isDesktop }"
      x-effect="document.documentElement.style.overflow = sidebarOpen && !isDesktop ? 'hidden' : ''"
      @resize.window.debounce.100ms="syncViewport()"
      @keydown.escape.window="if (sidebarOpen) { $event.preventDefault(); closeSidebar(); }">
    <a class="ft-skip-link" href="#main-content">Ir al contenido</a>

    <!-- Mobile Sidebar Overlay -->
    <div x-show="sidebarOpen && !isDesktop"
         x-transition:enter="transition-opacity ease-linear duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity ease-linear duration-300"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 z-40 bg-brand-deep/80 backdrop-blur-xs lg:hidden"
         aria-hidden="true"
         @click="closeSidebar()"
         style="display: none;"></div>

    <!-- Sidebar Navigation -->
    <aside id="main-navigation" x-ref="sidebar" aria-label="Navegación principal"
           :role="isDesktop ? null : 'dialog'"
           :aria-modal="sidebarOpen && !isDesktop ? 'true' : null"
           :aria-hidden="!isDesktop && !sidebarOpen"
           :inert="!isDesktop && !sidebarOpen"
           @keydown.tab="trapSidebarFocus($event)"
           class="ft-sidebar fixed inset-y-0 left-0 z-50 h-dvh w-72 max-w-[calc(100vw-2rem)] bg-brand-deep text-white flex flex-col transition-transform duration-300 ease-in-out lg:translate-x-0 lg:static lg:inset-auto"
           :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'">

        <!-- Institutional Brand Header -->
        <div class="ft-sidebar-brand p-5 border-b border-white/10 flex items-center justify-between shrink-0">
            <div class="flex items-center space-x-3">
                <div class="w-11 h-11 rounded-xl bg-white/10 p-1.5 flex items-center justify-center backdrop-blur-xs border border-white/20 shadow-md">
                    <img src="{{ asset('assets/institutional/logo_ft_umsa.svg') }}" class="w-full h-full object-contain" alt="Escudo FT-UMSA" onerror="this.onerror=null; this.src='{{ asset('assets/institutional/logo_ft_umsa.png') }}';">
                </div>
                <div>
                    <div class="text-[9px] font-bold uppercase tracking-widest text-accent">FT - UMSA</div>
                    <p class="text-[10px] text-slate-300 font-medium tracking-wide">Certificación Digital</p>
                </div>
            </div>
            <button type="button" x-ref="sidebarClose" @click="closeSidebar()" aria-label="Cerrar menú" class="lg:hidden min-h-11 min-w-11 shrink-0 inline-flex items-center justify-center text-slate-300 hover:text-white rounded-lg hover:bg-white/10">
                <x-icon name="x" class="w-6 h-6" />
            </button>
        </div>

        <!-- Navigation Links -->
        <nav class="flex-1 min-h-0 px-4 py-6 space-y-1.5 overflow-y-auto overscroll-y-contain" aria-label="Módulos del sistema" @click="if ($event.target.closest('a')) { closeSidebar(); }">

            <div class="px-3 pb-2 text-[10px] font-semibold tracking-wider text-slate-300/80 uppercase">Gestión Principal</div>

            <a href="{{ route('dashboard') }}"
               aria-current="{{ request()->routeIs('dashboard') ? 'page' : 'false' }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all {{ request()->routeIs('dashboard') ? 'bg-white/15 text-white shadow-inner font-semibold border-l-4 border-accent' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <x-icon name="house" />
                <span>Dashboard</span>
            </a>

            <a href="{{ route('certificates.index') }}"
               aria-current="{{ request()->routeIs('certificates.*') ? 'page' : 'false' }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all {{ request()->routeIs('certificates.*') ? 'bg-white/15 text-white shadow-inner font-semibold border-l-4 border-accent' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <x-icon name="file-text" />
                <span>Certificados</span>
            </a>

            <a href="{{ route('beneficiaries.index') }}"
               aria-current="{{ request()->routeIs('beneficiaries.*') ? 'page' : 'false' }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all {{ request()->routeIs('beneficiaries.*') ? 'bg-white/15 text-white shadow-inner font-semibold border-l-4 border-accent' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <x-icon name="users-round" />
                <span>Beneficiarios</span>
            </a>

            <a href="{{ route('activities.index') }}"
               aria-current="{{ request()->routeIs('activities.*') ? 'page' : 'false' }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all {{ request()->routeIs('activities.*') ? 'bg-white/15 text-white shadow-inner font-semibold border-l-4 border-accent' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <x-icon name="calendar-days" />
                <span>Actividades Académicas</span>
            </a>

            @if(auth()->user()->canManageTemplates() || (auth()->user()->isOperator() && auth()->user()->organizational_unit_id !== null))
                <a href="{{ route('templates.index') }}"
                   aria-current="{{ request()->routeIs('templates.*') ? 'page' : 'false' }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all {{ request()->routeIs('templates.*') ? 'bg-white/15 text-white shadow-inner font-semibold border-l-4 border-accent' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                    <x-icon name="palette" />
                    <span>Plantillas y Diseñador</span>
                </a>
            @endif

            <a href="{{ route('assets.index') }}"
               aria-current="{{ request()->routeIs('assets.*') ? 'page' : 'false' }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all {{ request()->routeIs('assets.*') ? 'bg-white/15 text-white shadow-inner font-semibold border-l-4 border-accent' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <x-icon name="image" />
                <span>Recursos Institucionales</span>
            </a>

            @if(auth()->user()->canAccessReports())
                <a href="{{ route('reports.index') }}"
                   aria-current="{{ request()->routeIs('reports.*') ? 'page' : 'false' }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all {{ request()->routeIs('reports.*') ? 'bg-white/15 text-white shadow-inner font-semibold border-l-4 border-accent' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                    <x-icon name="chart-no-axes-column-increasing" />
                    <span>Reportes</span>
                </a>
            @endif

            @if(auth()->user()->isAdmin())
                <div class="pt-4 px-3 pb-2 text-[10px] font-semibold tracking-wider text-slate-300/80 uppercase">Administración Central</div>

                <a href="{{ route('carreras-departamentos.index') }}"
                   aria-current="{{ request()->routeIs('carreras-departamentos.*') ? 'page' : 'false' }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all {{ request()->routeIs('carreras-departamentos.*') ? 'bg-white/15 text-white shadow-inner font-semibold border-l-4 border-accent' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                    <x-icon name="building-2" />
                    <span>Carreras y Departamentos</span>
                </a>

                <a href="{{ route('users.index') }}"
                   aria-current="{{ request()->routeIs('users.*') ? 'page' : 'false' }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all {{ request()->routeIs('users.*') ? 'bg-white/15 text-white shadow-inner font-semibold border-l-4 border-accent' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                    <x-icon name="users" />
                    <span>Usuarios y Roles</span>
                </a>

                <a href="{{ route('audit.index') }}"
                   aria-current="{{ request()->routeIs('audit.*') ? 'page' : 'false' }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all {{ request()->routeIs('audit.*') ? 'bg-white/15 text-white shadow-inner font-semibold border-l-4 border-accent' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                    <x-icon name="list-checks" />
                    <span>Auditoría de Acciones</span>
                </a>

                <a href="{{ route('settings.index') }}"
                   aria-current="{{ request()->routeIs('settings.*') ? 'page' : 'false' }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all {{ request()->routeIs('settings.*') ? 'bg-white/15 text-white shadow-inner font-semibold border-l-4 border-accent' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                    <x-icon name="settings" />
                    <span>Configuración</span>
                </a>
            @endif

            <div class="pt-4 px-3 pb-2 text-[10px] font-semibold tracking-wider text-slate-300/80 uppercase">Portal Público</div>

            <a href="{{ route('verification.index') }}" target="_blank" rel="noopener" aria-label="Verificador Público QR (se abre en otra pestaña)"
               class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium text-red-200 hover:bg-white/10 hover:text-white transition-all">
                <x-icon name="external-link" class="w-5 h-5 text-accent" />
                <span>Verificador Público QR</span>
            </a>

        </nav>

        <!-- User Profile & Sign Out Footer -->
        <div class="ft-sidebar-profile p-4 border-t border-white/10 flex items-center justify-between shrink-0">
            <div class="flex items-center space-x-3 overflow-hidden">
                <div class="w-9 h-9 rounded-full bg-action text-white font-bold flex items-center justify-center text-sm border border-red-400/40 shadow-sm shrink-0">
                    {{ substr(auth()->user()->name, 0, 2) }}
                </div>
                <div class="truncate">
                    <p class="text-xs font-semibold text-white truncate">{{ auth()->user()->name }}</p>
                    <div class="flex flex-wrap items-center gap-1 mt-0.5">
                        <span class="inline-flex items-center px-1.5 py-0.2 rounded text-[9px] font-medium {{ auth()->user()->isAdmin() ? 'bg-red-500/20 text-red-200 border border-red-500/40' : 'bg-blue-500/20 text-blue-200 border border-blue-500/40' }}">
                            {{ auth()->user()->role->display_name ?? 'Usuario' }}
                        </span>
                        @if(auth()->user()->organizationalUnit)
                            <span class="inline-flex items-center px-1.5 py-0.2 rounded text-[9px] font-medium bg-emerald-500/20 text-emerald-200 border border-emerald-500/40 truncate max-w-[130px]" title="{{ auth()->user()->organizationalUnit->name }}">
                                {{ auth()->user()->organizationalUnit->code }}
                            </span>
                        @endif
                    </div>
                </div>
            </div>

            <form method="POST" action="{{ route('logout') }}" class="ml-2 shrink-0">
                @csrf
                <button type="submit" title="Cerrar sesión" aria-label="Cerrar sesión" class="min-h-11 min-w-11 inline-flex items-center justify-center p-2 text-slate-300 hover:text-red-400 hover:bg-white/10 rounded-lg transition-colors cursor-pointer">
                    <x-icon name="log-out" class="w-5 h-5" />
                </button>
            </form>
        </div>
    </aside>

    <!-- Main Content Container -->
    <div class="ft-content-shell flex-1 flex flex-col min-w-0 bg-background" :inert="sidebarOpen && !isDesktop">

        <!-- Topbar Header -->
        <header class="ft-topbar bg-white border-b border-slate-200 px-6 py-4 flex items-center justify-between gap-3 sticky top-0 z-30">
            <div class="flex items-center gap-2 sm:gap-4 min-w-0">
                <button type="button" x-ref="sidebarToggle" @click="openSidebar()" aria-label="Abrir menú" aria-controls="main-navigation" :aria-expanded="sidebarOpen" class="lg:hidden min-h-11 min-w-11 shrink-0 inline-flex items-center justify-center rounded-xl text-slate-600 hover:text-brand hover:bg-brand-soft">
                    <x-icon name="menu" class="w-6 h-6" />
                </button>
                <div class="min-w-0">
                    <p class="ft-topbar-label truncate uppercase font-bold text-xs tracking-wider text-brand">
                        {{ auth()->user()->isUnitScoped() ? (auth()->user()->organizationalUnit->name ?? 'FACULTAD DE TECNOLOGÍA') : 'ADMINISTRACIÓN CENTRAL / TECNOLOGÍA UMSA' }}
                    </p>
                    <p class="ft-topbar-subtitle text-xs text-slate-500 flex items-center gap-2">
                        <span class="inline-flex items-center px-2.5 py-1 rounded-md bg-indigo-100 text-indigo-800 font-semibold border border-indigo-200"> {{ auth()->user()->role->display_name ?? 'Usuario' }}</span>
                        <span>- Sistema Oficial de Certificación</span>
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-3 shrink-0">
                <div class="hidden xl:flex items-center gap-2 text-xs text-brand bg-slate-100 px-3 py-1.5 rounded-full border border-slate-200">
                    <x-icon name="calendar-days" class="w-3.5 h-3.5 text-brand-hover" />
                    <span class="font-medium">{{ \Carbon\Carbon::now()->locale('es')->translatedFormat('l, d \d\e F \d\e Y') }}</span>
                </div>

                <a href="{{ route('activities.create') }}" aria-label="Nueva Actividad" class="min-h-11 inline-flex items-center gap-2 px-4 py-2 bg-brand hover:bg-brand-deep text-white text-xs font-bold rounded-xl shadow-xs hover:shadow-md transition-all active:scale-95 focus:ring-2 focus:ring-brand/40 cursor-pointer">
                    <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path></svg>
                    <span class="hidden sm:inline">Nueva Actividad</span><span class="sm:hidden">Nuevo</span>
                </a>
            </div>
        </header>

        <!-- Flash Messages -->
        <div class="ft-flash-messages px-6 pt-4" @if(request()->routeIs('templates.designer')) x-data="{ visible: true }" x-show="visible" @endif>
            @if(request()->routeIs('templates.designer') && (session('success') || session('error') || session('warning') || session('info') || $errors->any()))
                <button type="button" @click="visible = false" class="ft-editor-flash-close" aria-label="Cerrar notificación"><x-icon name="x" class="size-4 align-middle" /></button>
            @endif
            @if(session('success'))
                <div class="flex items-center p-4 mb-3 text-sm text-emerald-800 rounded-xl bg-emerald-50 border border-emerald-200 shadow-xs" role="alert">
                    <svg class="w-5 h-5 text-emerald-600 mr-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <div class="font-medium flex-1">{{ session('success') }}</div>
                </div>
            @endif

            @if(session('error'))
                <div class="flex items-center p-4 mb-3 text-sm text-red-800 rounded-xl bg-red-50 border border-red-200 shadow-xs" role="alert">
                    <svg class="w-5 h-5 text-red-600 mr-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <div class="font-medium flex-1">{{ session('error') }}</div>
                </div>
            @endif

            @if(session('warning'))
                <div class="flex items-center p-4 mb-3 text-sm text-amber-800 rounded-xl bg-amber-50 border border-amber-200 shadow-xs" role="alert">
                    <svg class="w-5 h-5 text-amber-600 mr-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    <div class="font-medium flex-1">{{ session('warning') }}</div>
                </div>
            @endif

            @if(session('info'))
                <div class="flex items-center p-4 mb-3 text-sm text-blue-800 rounded-xl bg-blue-50 border border-blue-200 shadow-xs" role="alert">
                    <svg class="w-5 h-5 text-blue-600 mr-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <div class="font-medium flex-1">{{ session('info') }}</div>
                </div>
            @endif

            @if ($errors->any())
                <div class="p-4 mb-3 text-sm text-red-800 rounded-xl bg-red-50 border border-red-200 shadow-xs">
                    <div class="font-bold mb-1 flex items-center gap-2">
                        <svg class="w-4 h-4 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <span>Por favor corrija los siguientes errores:</span>
                    </div>
                    <ul class="list-disc list-inside space-y-0.5 ml-6">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        <!-- Main Body Content -->
        <main id="main-content" class="ft-workspace {{ request()->routeIs('templates.designer') ? 'ft-designer' : '' }} flex-1 min-w-0" tabindex="-1">
            <div class="ft-page-heading">
                <p class="ft-eyebrow">VICEDECANATO / GESTIÓN INSTITUCIONAL</p>
                <h1>@yield('page-title', 'Panel de Control')</h1>
            </div>
            @yield('content')
        </main>

        <!-- Footer -->
        <footer class="bg-white border-t border-slate-200 px-6 py-3 flex flex-col sm:flex-row items-center justify-between text-xs text-slate-500 gap-2">
            <div>
                <span class="font-bold text-brand">Facultad de Tecnología</span> - Universidad Mayor de San Andrés (Av. Arce No. 2295)
            </div>
            <div class="text-[11px] text-slate-400">
                Sistema Oficial de Certificación Digital &copy; {{ date('Y') }} Vicedecanato
            </div>
        </footer>
    </div>

    @livewireScripts
    @stack('scripts')
</body>
</html>
