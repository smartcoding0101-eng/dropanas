@extends('layouts.app')

@section('title', 'Dashboard Principal | Bolidrop Bolivia')

@section('content')
<div class="space-y-8" x-data="adminDashboard()">

    <x-page-header
        title="Bienvenido de nuevo, Alejandro!"
        subtitle="Monitoreo en vivo de recaudación contra entrega, despachos con DEX y comisiones."
        icon="fa-solid fa-chart-pie"
        badge="Tenant Admin • Panel de Control de la Plataforma">
        <x-slot:actions>
            <form action="{{ route('admin.purge-records') }}" method="POST" onsubmit="return confirm('⚠️ ¿CONFIRMAS VACIAR EL 100% DE LOS REGISTROS DEL SISTEMA?\n\nEsta acción eliminará TODOS los productos, almacenes, categorías, transportadoras, pedidos, rendiciones, kardex, transacciones y archivos adjuntos del disco, reseteando todas las billeteras a Bs. 0.00 y conservando únicamente los 4 usuarios oficiales de Bolidrop (con sus contraseñas actuales).');" class="inline">
                @csrf
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-red-600/80 hover:bg-red-600 border border-red-400/40 text-xs font-bold text-white shadow-sm transition inline-flex items-center gap-1.5 cursor-pointer" title="Vaciar el 100% de registros, catálogos y archivos manteniendo solo los 4 usuarios oficiales de Bolidrop">
                    <i class="fa-solid fa-trash-can"></i> Vaciar Registros
                </button>
            </form>
            <span class="px-3.5 py-2 rounded-xl bg-white/10 border border-white/20 text-xs font-semibold text-white backdrop-blur-sm">
                <i class="fa-regular fa-calendar mr-1.5 text-emerald-300"></i> Hoy: {{ date('d M, Y') }}
            </span>
        </x-slot:actions>
    </x-page-header>

    <!-- Mensaje de Notificación Reactiva -->
    <div x-show="toast.show" x-cloak
        x-transition:enter="transition ease-out duration-300"
        x-transition:enter-start="opacity-0 -translate-y-2"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-200"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 -translate-y-2"
        class="p-4 rounded-xl text-xs font-semibold flex items-center justify-between shadow-md"
        :class="toast.type === 'success' ? 'bg-emerald-50 border border-emerald-200 text-emerald-800' : 'bg-red-50 border border-red-200 text-red-800'">
        <div class="flex items-center gap-2">
            <i class="fa-solid" :class="toast.type === 'success' ? 'fa-circle-check text-emerald-600' : 'fa-circle-exclamation text-red-600'"></i>
            <span x-text="toast.message"></span>
        </div>
        <button @click="toast.show = false" class="text-slate-400 hover:text-slate-600">
            <i class="fa-solid fa-xmark"></i>
        </button>
    </div>

    <!-- TARJETAS DE MÉTRICAS (Stripe & Linear Executive Overlap) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 !-mt-14 relative z-10">
        
        <!-- Total Recaudación BOB (Interactive Sparkline with Hover Readout) -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200/80 shadow-sm space-y-4 interactive-card"
             x-data="{ activeBar: null, bars: [
                { day: 'Lun', amount: 'Bs 3,820', h: 'h-4', bg: 'bg-[#4F46E5]/40' },
                { day: 'Mar', amount: 'Bs 5,140', h: 'h-6', bg: 'bg-[#4F46E5]/55' },
                { day: 'Mié', amount: 'Bs 4,690', h: 'h-5', bg: 'bg-[#4F46E5]/45' },
                { day: 'Jue', amount: 'Bs 6,410', h: 'h-7', bg: 'bg-[#4F46E5]/75' },
                { day: 'Vie', amount: 'Bs 7,250', h: 'h-8', bg: 'bg-[#4F46E5]/90' },
                { day: 'Hoy', amount: 'Bs 8,490', h: 'h-9', bg: 'bg-[#4F46E5]' }
             ] }">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-[#4F46E5] uppercase tracking-wider">Volumen Total (BOB)</span>
                <div class="w-8 h-8 rounded-xl bg-indigo-50 text-[#4F46E5] border border-indigo-200/80 flex items-center justify-center text-xs">
                    <i class="fa-solid fa-chart-line"></i>
                </div>
            </div>
            <div class="space-y-1">
                <div class="text-3xl font-extrabold text-[#0F172A] font-heading" data-countup>
                    Bs {{ number_format($stats['total_volume_bob'] ?? 0, 2) }}
                </div>
                <div class="text-[11px] font-semibold flex items-center justify-between">
                    <span class="text-[#10B981] flex items-center gap-1" x-show="!activeBar">
                        <i class="fa-solid fa-arrow-trend-up"></i>
                        <span>Recaudación real acumulada</span>
                    </span>
                    <span class="text-[#4F46E5] font-mono font-bold" x-show="activeBar" x-cloak
                          x-text="activeBar ? (activeBar.day + ': ' + activeBar.amount) : ''"></span>
                </div>
            </div>
            <!-- Gráfica interactiva animada en Electric Indigo -->
            <div class="h-10 w-full bg-slate-50/90 rounded-lg flex items-end px-1.5 pb-1 gap-1.5 border border-slate-100">
                <template x-for="(b, idx) in bars" :key="idx">
                    <div class="w-1/6 rounded-t sparkline-bar cursor-pointer"
                         :class="[b.h, b.bg]"
                         @mouseenter="activeBar = b"
                         @mouseleave="activeBar = null"></div>
                </template>
            </div>
        </div>

        <!-- Pedidos Nuevos COD -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200/80 shadow-sm space-y-4 interactive-card">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-[#0F172A] uppercase tracking-wider">Total Pedidos</span>
                <div class="w-8 h-8 rounded-xl bg-emerald-50 text-[#10B981] border border-emerald-200/80 flex items-center justify-center text-xs">
                    <i class="fa-solid fa-cart-shopping"></i>
                </div>
            </div>
            <div class="space-y-1">
                <div class="text-3xl font-extrabold text-[#0F172A] font-heading" data-countup>
                    {{ $stats['total_orders'] ?? 0 }}
                </div>
                <div class="text-[11px] text-[#10B981] font-semibold flex items-center gap-1">
                    <i class="fa-solid fa-arrow-trend-up"></i>
                    <span>Órdenes contra entrega registradas</span>
                </div>
            </div>
            <div class="text-xs text-slate-500 pt-2 border-t border-slate-100 flex justify-between items-center">
                <span>Despachos activos:</span>
                <strong class="text-[#0F172A] flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#10B981] animate-ping"></span>
                    <span>{{ $stats['active_dispatches'] ?? 0 }} órdenes en ruta</span>
                </strong>
            </div>
        </div>

        <!-- Pagos Pendientes por Conciliar -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200/80 shadow-sm space-y-4 interactive-card">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-[#4F46E5] uppercase tracking-wider">Recaudación Pendiente</span>
                <div class="w-8 h-8 rounded-xl bg-indigo-50 text-[#4F46E5] border border-indigo-200/80 flex items-center justify-center text-xs">
                    <i class="fa-solid fa-wallet"></i>
                </div>
            </div>
            <div class="space-y-1">
                <div class="text-3xl font-extrabold text-[#4F46E5] font-heading font-mono" data-countup>
                    Bs {{ number_format($stats['pending_cod_bob'] ?? 0, 2) }}
                </div>
                <div class="text-[11px] text-slate-500">
                    En poder de transportadoras DEX / Cartero
                </div>
            </div>
            <div class="text-xs text-slate-500 pt-2 border-t border-slate-100 flex justify-between items-center">
                <span>Próxima liquidación:</span>
                <strong class="text-[#0F172A]">Hoy a las 18:00</strong>
            </div>
        </div>

        <!-- Efectividad de Entrega DEX Bolivia -->
        @php
            $totalOrd = (int) ($stats['total_orders'] ?? 0);
            $delivOrd = (int) ($stats['delivered_orders'] ?? 0);
            $pendOrd  = (int) ($stats['pending_orders'] ?? 0);
            $effPct   = $totalOrd > 0 ? round(($delivOrd / $totalOrd) * 100) : 100;
        @endphp
        <div class="bg-white rounded-2xl p-6 border border-slate-200/80 shadow-sm space-y-4 interactive-card">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">Efectividad DEX Bolivia</span>
                <div class="w-8 h-8 rounded-xl bg-emerald-50 text-[#10B981] border border-emerald-200/80 flex items-center justify-center text-xs">
                    <i class="fa-solid fa-truck-fast"></i>
                </div>
            </div>
            <div class="flex items-center justify-between">
                <div class="space-y-1">
                    <div class="text-3xl font-extrabold text-[#0F172A] font-heading" data-countup>
                        {{ $effPct }}%
                    </div>
                    <div class="text-[11px] text-slate-500">Entregas efectivas</div>
                </div>
                <!-- Anillo de progreso animado en Esmeralda -->
                <div class="relative w-14 h-14 rounded-full border-4 border-indigo-100 flex items-center justify-center group">
                    <div class="absolute inset-0 rounded-full border-4 border-[#10B981] border-t-transparent -rotate-45 progress-ring-animated"></div>
                    <span class="text-[11px] font-bold text-[#0F172A] group-hover:scale-110 transition-transform" data-countup>{{ $effPct }}%</span>
                </div>
            </div>
            <div class="text-xs text-slate-500 pt-2 border-t border-slate-100 flex justify-between items-center text-[11px]">
                <span class="text-emerald-700 font-semibold">{{ $delivOrd }} Entregados</span>
                <span class="text-[#4F46E5] font-bold">{{ $pendOrd }} Pendientes</span>
            </div>
        </div>

    </div>

    <!-- ===================================================================== -->
    <!-- CENTRO DE CONTROL & GOBERNANZA OPERATIVA (PROVEEDORES, VENDEDORES, COURIER) -->
    <!-- ===================================================================== -->
    <div class="bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 rounded-2xl p-5 border border-indigo-900/40 shadow-xl text-white">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-4 border-b border-white/10">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-indigo-500 to-emerald-500 flex items-center justify-center text-white shadow-md text-base">
                    <i class="fa-solid fa-tower-broadcast animate-pulse"></i>
                </div>
                <div>
                    <h3 class="font-bold text-base font-heading text-white flex items-center gap-2">
                        <span>Control Global de Actores del Ecosistema</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">Supervisión Activa</span>
                    </h3>
                    <p class="text-xs text-slate-300">Auditoría en tiempo real, supervisión de megabodegas, tiendas dropshipper y rutas DEX Bolivia</p>
                </div>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                <a href="{{ route('admin.recargas.index') }}" class="px-3.5 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-xs font-semibold text-white transition inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-money-bill-transfer text-emerald-300"></i> Recargas & Retiros
                    @php 
                        $pendingTopupsHeaderCount = \App\Models\WalletTopup::where('status', 'pending')->count();
                        $pendingWithdrawalsHeaderCount = \App\Models\WalletWithdrawal::where('status', 'pending')->count();
                        $totalPendingFintech = $pendingTopupsHeaderCount + $pendingWithdrawalsHeaderCount;
                    @endphp
                    @if($totalPendingFintech > 0)
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-amber-500 text-white font-bold font-mono">{{ $totalPendingFintech }}</span>
                    @endif
                </a>
                <a href="{{ url('/panel/admin/kardex') }}" class="px-3.5 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-xs font-semibold text-white transition inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-boxes-stacked text-amber-300"></i> Kardex Global
                </a>
                <a href="{{ url('/settlements') }}" class="px-3.5 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-xs font-semibold text-white transition inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-money-check-dollar text-emerald-300"></i> Liquidaciones
                </a>
                <a href="{{ url('/reporte') }}" class="px-3.5 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-xs font-semibold text-white transition inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-chart-column text-indigo-300"></i> Reporte Comercial
                </a>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-4">
            <!-- 1. Control Proveedores Mayoristas -->
            <div class="bg-white/5 hover:bg-white/10 border border-white/10 rounded-xl p-4 transition space-y-3 group">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-lg bg-amber-500/20 text-amber-300 border border-amber-500/30 flex items-center justify-center text-sm">
                            <i class="fa-solid fa-warehouse"></i>
                        </div>
                        <div>
                            <div class="text-xs font-bold text-white">Megabodegas Proveedores</div>
                            <div class="text-[10px] text-slate-400">{{ $stats['total_providers'] ?? 0 }} proveedores registrados</div>
                        </div>
                    </div>
                    <span class="text-xs font-mono font-bold text-amber-300">{{ $stats['total_products'] ?? 0 }} SKUs</span>
                </div>
                <p class="text-[11px] text-slate-300 leading-snug">
                    Supervisa catálogos de fábrica, stock en almacenes y liquidaciones de costo mayorista.
                </p>
                <div class="pt-1 flex items-center gap-2">
                    <button type="button" @click.stop="openCreateProviderModal()"
                        class="flex-1 py-2 px-3 rounded-lg text-xs font-bold bg-amber-500 hover:bg-amber-400 text-slate-950 transition flex items-center justify-center gap-1.5 shadow-sm cursor-pointer"
                        title="Abrir formulario para registrar un nuevo proveedor mayorista">
                        <i class="fa-solid fa-plus font-black"></i>
                        <span>Crear Proveedor</span>
                    </button>
                    <a href="{{ url('/panel/proveedor') }}"
                        class="py-2 px-3 rounded-lg text-xs font-bold bg-white/10 hover:bg-white/20 border border-white/20 text-white transition flex items-center justify-center gap-1.5"
                        title="Supervisar Megabodega de Proveedores">
                        <i class="fa-solid fa-warehouse text-amber-300"></i>
                        <span>Ver Bodega</span>
                    </a>
                </div>
            </div>

            <!-- 2. Control Vendedores Dropshippers -->
            <div class="bg-white/5 hover:bg-white/10 border border-white/10 rounded-xl p-4 transition space-y-3 group">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-lg bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 flex items-center justify-center text-sm">
                            <i class="fa-solid fa-store"></i>
                        </div>
                        <div>
                            <div class="text-xs font-bold text-white">Vendedores Dropshippers</div>
                            <div class="text-[10px] text-slate-400">{{ $stats['total_dropshippers'] ?? 0 }} tiendas activas</div>
                        </div>
                    </div>
                    <span class="text-xs font-mono font-bold text-emerald-300">{{ $stats['total_orders'] ?? 0 }} pedidos</span>
                </div>
                <p class="text-[11px] text-slate-300 leading-snug">
                    Controla carteras, billeteras de comisiones, integraciones de tienda Shopify y retiros bancarios.
                </p>
                <div class="pt-1 flex items-center gap-2">
                    <button type="button" @click.stop="openCreateDropshipperModal()"
                        class="flex-1 py-2 px-3 rounded-lg text-xs font-bold bg-emerald-500 hover:bg-emerald-400 text-slate-950 transition flex items-center justify-center gap-1.5 shadow-sm cursor-pointer"
                        title="Abrir formulario para registrar un nuevo vendedor dropshipper">
                        <i class="fa-solid fa-plus font-black"></i>
                        <span>Crear Vendedor</span>
                    </button>
                    <a href="{{ url('/panel/dropshipper') }}"
                        class="py-2 px-3 rounded-lg text-xs font-bold bg-white/10 hover:bg-white/20 border border-white/20 text-white transition flex items-center justify-center gap-1.5"
                        title="Supervisar Tienda y Billetera del Dropshipper">
                        <i class="fa-solid fa-store text-emerald-300"></i>
                        <span>Ver Tienda</span>
                    </a>
                </div>
            </div>

            <!-- 3. Control Courier Logístico DEX Bolivia -->
            <div class="bg-white/5 hover:bg-white/10 border border-white/10 rounded-xl p-4 transition space-y-3 group">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-lg bg-sky-500/20 text-sky-300 border border-sky-500/30 flex items-center justify-center text-sm">
                            <i class="fa-solid fa-truck-fast"></i>
                        </div>
                        <div>
                            <div class="text-xs font-bold text-white">Logística DEX Bolivia</div>
                            <div class="text-[10px] text-slate-400">{{ $stats['active_dispatches'] ?? 0 }} paquetes en ruta</div>
                        </div>
                    </div>
                    <span class="text-xs font-mono font-bold text-sky-300">Bs {{ number_format($stats['pending_cod_bob'] ?? 0, 0) }}</span>
                </div>
                <p class="text-[11px] text-slate-300 leading-snug">
                    Hoja de ruta diaria, recaudo COD contra entrega, resolución de novedades y liquidaciones.
                </p>
                <div class="pt-1 flex items-center gap-2">
                    <a href="{{ url('/panel/carrier') }}"
                        class="flex-1 py-2 px-2.5 rounded-lg text-xs font-bold bg-sky-500 hover:bg-sky-400 text-slate-950 transition flex items-center justify-center gap-1 shadow-sm">
                        <span>Hoja de Ruta</span>
                        <i class="fa-solid fa-route text-[10px]"></i>
                    </a>
                    <a href="{{ url('/panel/carrier/reportes') }}"
                        class="flex-1 py-2 px-2.5 rounded-lg text-xs font-bold bg-white/10 hover:bg-white/20 border border-white/20 text-white transition flex items-center justify-center gap-1">
                        <span>Reportes DEX</span>
                        <i class="fa-solid fa-chart-pie text-[10px] text-purple-300"></i>
                    </a>
                </div>
                <div class="pt-1">
                    <a href="{{ route('admin.carriers.index') }}"
                        class="w-full py-1.5 px-2.5 rounded-lg text-xs font-bold bg-white/10 hover:bg-white/20 border border-white/20 text-white transition flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-truck-fast text-sky-300 text-[11px]"></i>
                        <span>Gestionar Couriers & Coberturas</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- BOLIDROP FINTECH CLEARING HOUSE: RECARGAS, RENDICIONES & COMISIONES    -->
    <!-- ===================================================================== -->
    <div id="fintech-clearing-hub" class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden"
         x-data="{ activeFinTab: 'topups' }">
        <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-indigo-600 to-indigo-700 text-white flex items-center justify-center font-bold text-lg shadow-sm">
                    <i class="fa-solid fa-building-columns"></i>
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-[#0F172A] font-heading flex items-center gap-2">
                        <span>Bolidrop FinTech Central Clearing House</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">Billeteras &amp; Rendición COD</span>
                    </h3>
                    <p class="text-xs text-slate-500">Aprobación de recargas prepago, liquidaciones de recaudo courier y control de comisiones (5 Bs)</p>
                </div>
            </div>

            <!-- Tabs selector -->
            <div class="inline-flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200">
                <button @click="activeFinTab = 'topups'"
                    :class="activeFinTab === 'topups' ? 'bg-white text-indigo-700 shadow-xs font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="px-3 py-1.5 rounded-lg text-xs transition flex items-center gap-1.5 cursor-pointer">
                    <i class="fa-solid fa-qrcode text-emerald-600"></i>
                    <span>Recargas Pendientes</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-amber-500 text-white font-bold">{{ $pendingTopups->count() }}</span>
                </button>
                <button @click="activeFinTab = 'withdrawals'"
                    :class="activeFinTab === 'withdrawals' ? 'bg-white text-indigo-700 shadow-xs font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="px-3 py-1.5 rounded-lg text-xs transition flex items-center gap-1.5 cursor-pointer">
                    <i class="fa-solid fa-arrow-up-from-bracket text-indigo-600"></i>
                    <span>Retiros Pendientes</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-indigo-600 text-white font-bold">{{ $pendingWithdrawals->count() }}</span>
                </button>
                <button @click="activeFinTab = 'settlements'"
                    :class="activeFinTab === 'settlements' ? 'bg-white text-indigo-700 shadow-xs font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="px-3 py-1.5 rounded-lg text-xs transition flex items-center gap-1.5 cursor-pointer">
                    <i class="fa-solid fa-receipt text-slate-600"></i>
                    <span>Rendiciones Courier</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-amber-500 text-white font-bold">{{ $pendingCarrierSettlements->count() }}</span>
                </button>
                <button @click="activeFinTab = 'settings'"
                    :class="activeFinTab === 'settings' ? 'bg-white text-indigo-700 shadow-xs font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="px-3 py-1.5 rounded-lg text-xs transition flex items-center gap-1.5 cursor-pointer">
                    <i class="fa-solid fa-sliders text-amber-500"></i>
                    <span>Comisiones Bolidrop (5 Bs)</span>
                </button>
            </div>
        </div>

        <!-- TAB 1: RECARGAS PENDIENTES -->
        <div x-show="activeFinTab === 'topups'">
            <div class="px-5 py-3 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                <span class="text-slate-600">Mostrando solicitudes pendientes de validación en la cola operativa.</span>
                <a href="{{ route('admin.recargas.index') }}" class="font-bold text-indigo-600 hover:text-indigo-800 flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-money-bill-transfer"></i>
                    <span>Abrir Historial Completo &amp; Menú Independiente de Recargas</span>
                    <i class="fa-solid fa-arrow-right text-[10px]"></i>
                </a>
            </div>
            <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-4">Código Recarga</th>
                        <th class="py-3 px-4">Usuario / Rol</th>
                        <th class="py-3 px-4">Fecha</th>
                        <th class="py-3 px-4 text-right">Monto Solicitado</th>
                        <th class="py-3 px-4">Método / Ref</th>
                        <th class="py-3 px-4">Comprobante</th>
                        <th class="py-3 px-4 text-center">Acciones de Aprobación</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium bg-white">
                    @forelse($pendingTopups as $topup)
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="py-3.5 px-4 font-mono font-bold text-[#0F172A]">{{ $topup->topup_number }}</td>
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-900">{{ $topup->user?->name ?? 'Usuario' }}</div>
                                <div class="text-[10px] text-slate-500 capitalize">{{ $topup->user?->role ?? 'dropshipper' }} • {{ $topup->user?->email }}</div>
                            </td>
                            <td class="py-3.5 px-4 text-slate-500">{{ $topup->created_at->format('d/m/Y H:i') }}</td>
                            <td class="py-3.5 px-4 text-right font-mono font-black text-emerald-600 text-sm">
                                Bs. {{ number_format($topup->amount_bob, 2) }}
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="font-semibold text-slate-800">{{ $topup->payment_method === 'qr_bolivia' ? 'QR Simple' : 'Transferencia Bancaria' }}</div>
                                <div class="text-[10px] font-mono text-slate-500">Ref: {{ $topup->bank_reference ?? 'S/R' }}</div>
                            </td>
                            <td class="py-3.5 px-4">
                                @if($topup->receipt_path)
                                    <a href="{{ asset('storage/' . $topup->receipt_path) }}" target="_blank"
                                       class="inline-flex items-center gap-1 text-[11px] font-bold text-indigo-600 hover:text-indigo-800 underline">
                                        <i class="fa-solid fa-file-invoice"></i> Ver Voucher
                                    </a>
                                @else
                                    <span class="text-slate-400">Sin voucher</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    <form action="{{ route('admin.fintech.topups.approve', $topup->id) }}" method="POST">
                                        @csrf
                                        <button type="submit" onclick="return confirm('¿Aprobar recarga de Bs. {{ number_format($topup->amount_bob, 2) }} y acreditar a la billetera de {{ $topup->user?->name }}?')"
                                            class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-xs flex items-center gap-1 cursor-pointer transition">
                                            <i class="fa-solid fa-check"></i> Aprobar
                                        </button>
                                    </form>
                                    <form action="{{ route('admin.fintech.topups.reject', $topup->id) }}" method="POST">
                                        @csrf
                                        <button type="submit" onclick="return confirm('¿Rechazar esta solicitud de recarga?')"
                                            class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-xs flex items-center gap-1 cursor-pointer transition">
                                            <i class="fa-solid fa-xmark"></i> Rechazar
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-400">
                                <i class="fa-solid fa-circle-check text-2xl text-emerald-500 mb-1"></i>
                                <div>No hay solicitudes de recarga pendientes de aprobación.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </div>

        <!-- TAB: RETIROS PENDIENTES -->
        <div x-show="activeFinTab === 'withdrawals'">
            <div class="px-5 py-3 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                <span class="text-slate-600">Mostrando solicitudes de retiro bancario y QR pendientes de transferencia por la administración.</span>
                <a href="{{ route('admin.recargas.index', ['tab' => 'withdrawals']) }}" class="font-bold text-indigo-600 hover:text-indigo-800 flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-money-bill-transfer"></i>
                    <span>Abrir Mesa Completa de Retiros</span>
                    <i class="fa-solid fa-arrow-right text-[10px]"></i>
                </a>
            </div>
            <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-4">Código Retiro</th>
                        <th class="py-3 px-4">Beneficiario / Rol</th>
                        <th class="py-3 px-4">Fecha</th>
                        <th class="py-3 px-4 text-right">Monto a Desembolsar</th>
                        <th class="py-3 px-4">Método / Destino Bancario</th>
                        <th class="py-3 px-4">QR de Cobro</th>
                        <th class="py-3 px-4 text-center">Acciones de Desembolso</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium bg-white">
                    @forelse($pendingWithdrawals as $withd)
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="py-3.5 px-4 font-mono font-bold text-[#0F172A]">{{ $withd->withdrawal_number }}</td>
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-900">{{ $withd->user?->name ?? 'Usuario' }}</div>
                                <div class="text-[10px] text-slate-500 font-mono">{{ $withd->user?->email }} • <span class="capitalize">{{ $withd->user?->role }}</span></div>
                            </td>
                            <td class="py-3.5 px-4 text-slate-500">{{ $withd->created_at->format('d/m/Y H:i') }}</td>
                            <td class="py-3.5 px-4 text-right font-mono font-black text-rose-600 text-sm">
                                Bs. {{ number_format((float)$withd->amount_bob, 2) }}
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-800">{{ $withd->bank_name ?? 'Transferencia Bancaria' }}</div>
                                <div class="text-[11px] text-slate-500 font-mono">Cta: {{ $withd->account_number ?? 'S/N' }}</div>
                                <div class="text-[10px] text-slate-400">Titular: {{ $withd->beneficiary_name }} (CI/NIT: {{ $withd->document_id ?? 'N/D' }})</div>
                            </td>
                            <td class="py-3.5 px-4">
                                @if($withd->qr_code_path)
                                    <a href="{{ asset('storage/' . $withd->qr_code_path) }}" target="_blank"
                                       class="inline-flex items-center gap-1 text-[11px] font-bold text-indigo-600 hover:text-indigo-800 underline">
                                        <i class="fa-solid fa-qrcode text-emerald-600"></i> Ver QR Cobro
                                    </a>
                                @else
                                    <span class="text-slate-400">Transferencia</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    <form action="{{ route('admin.recargas.withdrawals.approve', $withd->id) }}" method="POST" class="inline">
                                        @csrf
                                        <input type="hidden" name="transfer_reference" value="TRANSF-DIRECTA-{{ date('ymd') }}">
                                        <input type="hidden" name="admin_notes" value="Transferencia realizada desde Panel Administrador">
                                        <button type="submit" onclick="return confirm('¿Confirmas que ya realizaste la transferencia bancaria o pago QR por Bs. {{ number_format((float)$withd->amount_bob, 2) }} a {{ $withd->beneficiary_name }}?')"
                                            class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-xs flex items-center gap-1 cursor-pointer transition">
                                            <i class="fa-solid fa-check"></i> Marcar Pagado
                                        </button>
                                    </form>
                                    <form action="{{ route('admin.recargas.withdrawals.reject', $withd->id) }}" method="POST" class="inline">
                                        @csrf
                                        <input type="hidden" name="reason" value="Datos bancarios incorrectos o cuenta no verificada">
                                        <button type="submit" onclick="return confirm('¿Rechazar este retiro y reembolsar Bs. {{ number_format((float)$withd->amount_bob, 2) }} a la billetera de {{ $withd->user?->name }}?')"
                                            class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-xs flex items-center gap-1 cursor-pointer transition">
                                            <i class="fa-solid fa-xmark"></i> Rechazar
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-400">
                                <i class="fa-solid fa-circle-check text-2xl text-emerald-500 mb-1"></i>
                                <div>No hay solicitudes de retiro pendientes de procesar.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </div>

        <!-- TAB 2: RENDICIONES COURIER PENDIENTES -->
        <div x-show="activeFinTab === 'settlements'" class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-4">Nro Rendición</th>
                        <th class="py-3 px-4">Carrier / Transportista</th>
                        <th class="py-3 px-4">Fecha</th>
                        <th class="py-3 px-4 text-right">Recaudo Total</th>
                        <th class="py-3 px-4 text-right">Fletes Retenidos</th>
                        <th class="py-3 px-4 text-right">Depósito Neto Bolidrop</th>
                        <th class="py-3 px-4">Comprobante</th>
                        <th class="py-3 px-4 text-center">Acciones de Liquidación</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium bg-white">
                    @forelse($pendingCarrierSettlements as $st)
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="py-3.5 px-4 font-mono font-bold text-[#0F172A]">{{ $st->settlement_number }}</td>
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-900">{{ $st->carrier?->name ?? 'DEX Express' }}</div>
                                <div class="text-[10px] text-slate-500">{{ $st->orders_count ?? $st->orders()->count() }} órdenes cubiertas</div>
                            </td>
                            <td class="py-3.5 px-4 text-slate-500">{{ $st->created_at->format('d/m/Y H:i') }}</td>
                            <td class="py-3.5 px-4 text-right font-mono font-bold text-slate-900">
                                Bs. {{ number_format($st->total_collected_bob, 2) }}
                            </td>
                            <td class="py-3.5 px-4 text-right font-mono font-bold text-emerald-600">
                                -Bs. {{ number_format($st->courier_fees_earned_bob, 2) }}
                            </td>
                            <td class="py-3.5 px-4 text-right font-mono font-black text-indigo-700 text-sm">
                                Bs. {{ number_format($st->net_deposit_amount_bob, 2) }}
                            </td>
                            <td class="py-3.5 px-4">
                                @if($st->deposit_receipt_path)
                                    <a href="{{ asset('storage/' . $st->deposit_receipt_path) }}" target="_blank"
                                       class="inline-flex items-center gap-1 text-[11px] font-bold text-indigo-600 hover:text-indigo-800 underline">
                                        <i class="fa-solid fa-file-invoice"></i> Ver Voucher
                                    </a>
                                @else
                                    <span class="text-slate-400 font-mono">{{ $st->bank_reference ?? 'S/R' }}</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    <form action="{{ route('admin.fintech.carrier_settlements.approve', $st->id) }}" method="POST">
                                        @csrf
                                        <button type="submit" onclick="return confirm('¿Aprobar liquidación de ruta? Esto dispersará automáticamente los fondos: reembolsará al vendedor su capital + utilidad, pagará al proveedor descontando 5 Bs, y liquidará los pedidos con cero descuadre contable.')"
                                            class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-xs flex items-center gap-1 cursor-pointer transition">
                                            <i class="fa-solid fa-bolt text-amber-300"></i> Liquidar y Dispersar
                                        </button>
                                    </form>
                                    <form action="{{ route('admin.fintech.carrier_settlements.reject', $st->id) }}" method="POST">
                                        @csrf
                                        <button type="submit" onclick="return confirm('¿Rechazar esta rendición de recaudo?')"
                                            class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-xs flex items-center gap-1 cursor-pointer transition">
                                            <i class="fa-solid fa-xmark"></i> Rechazar
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-8 text-center text-slate-400">
                                <i class="fa-solid fa-circle-check text-2xl text-indigo-500 mb-1"></i>
                                <div>No hay rendiciones de caja courier pendientes de conciliación.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- TAB 3: CONFIGURACIÓN DE COMISIONES BOLIDROP (5 Bs) -->
        <div x-show="activeFinTab === 'settings'" class="p-6">
            <form action="{{ route('admin.fintech.settings.update') }}" method="POST" enctype="multipart/form-data" class="max-w-3xl space-y-5">
                @csrf
                <div class="p-4 bg-indigo-50/70 rounded-xl border border-indigo-200/80 text-xs text-indigo-950 space-y-1">
                    <div class="font-bold flex items-center gap-1.5 text-sm">
                        <i class="fa-solid fa-circle-info text-indigo-600"></i>
                        <span>Reglas de Monetización Bolidrop FinTech:</span>
                    </div>
                    <p class="text-[11px] leading-relaxed text-indigo-900">
                        Por cada transacción/pedido exitoso, la plataforma cobra una comisión configurable tanto al <strong>vendedor dropshipper</strong> (por venta realizada) como al <strong>proveedor mayorista</strong> (por liquidación de producto). El valor base inicial es de <strong>5.00 Bs</strong> para cada parte (total 10.00 Bs de margen para Bolidrop).
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Comisión Vendedor Dropshipper (Bs.):
                        </label>
                        <div class="relative">
                            <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 font-mono font-bold">Bs</span>
                            <input type="number" step="0.50" min="0" name="seller_commission_bob" required
                                value="{{ $financialSettings->seller_commission_bob ?? 5.00 }}"
                                class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-900 font-mono font-bold text-sm focus:bg-white focus:outline-none focus:border-indigo-500">
                        </div>
                        <p class="text-[10px] text-slate-500 mt-1">Descontada al vendedor al prepagar la orden.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Comisión Proveedor Mayorista (Bs.):
                        </label>
                        <div class="relative">
                            <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 font-mono font-bold">Bs</span>
                            <input type="number" step="0.50" min="0" name="provider_commission_bob" required
                                value="{{ $financialSettings->provider_commission_bob ?? 5.00 }}"
                                class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-900 font-mono font-bold text-sm focus:bg-white focus:outline-none focus:border-indigo-500">
                        </div>
                        <p class="text-[10px] text-slate-500 mt-1">Descontada del costo total mayorista al liquidar.</p>
                    </div>
                </div>

                <div class="pt-2 border-t border-slate-100 space-y-4">
                    <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Datos Bancarios para Recaudaciones y Recargas Bolidrop</h4>
                    
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Correo Electrónico para Recibir Solicitudes (Admin):</label>
                        <input type="email" name="admin_notification_email" value="{{ $financialSettings->getEffectiveAdminEmail() }}"
                            class="w-full p-2.5 rounded-xl border border-slate-200 text-xs bg-slate-50 focus:bg-white focus:outline-none focus:border-indigo-500">
                        <p class="text-[10px] text-slate-500 mt-0.5">El sistema enviará el comprobante (imagen o PDF) a esta dirección para su validación.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Nombre del Banco:</label>
                            <input type="text" name="bank_name" value="{{ $financialSettings->bank_name ?? 'Banco Unión S.A.' }}"
                                class="w-full p-2.5 rounded-xl border border-slate-200 text-xs bg-slate-50 focus:bg-white focus:outline-none focus:border-indigo-500">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Número de Cuenta Fiscal:</label>
                            <input type="text" name="bank_account_number" value="{{ $financialSettings->bank_account_number ?? '100000-4829104-BOB' }}"
                                class="w-full p-2.5 rounded-xl border border-slate-200 text-xs font-mono bg-slate-50 focus:bg-white focus:outline-none focus:border-indigo-500">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Titular de la Cuenta:</label>
                            <input type="text" name="bank_account_name" value="{{ $financialSettings->bank_account_name ?? 'Bolidrop FinTech Logística Bolivia S.R.L.' }}"
                                class="w-full p-2.5 rounded-xl border border-slate-200 text-xs bg-slate-50 focus:bg-white focus:outline-none focus:border-indigo-500">
                        </div>
                    </div>

                    <!-- Código QR Oficial -->
                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 flex flex-col sm:flex-row items-center gap-4">
                        <img src="{{ $financialSettings->getEffectiveQrImageUrl() }}" alt="QR Simple Oficial"
                            class="w-20 h-20 rounded-xl border border-slate-200 bg-white p-1 object-contain shrink-0">
                        <div class="flex-1 space-y-1">
                            <label class="block text-[11px] font-bold text-slate-700">Subir / Cambiar Código QR Oficial:</label>
                            <input type="file" name="qr_image" accept="image/*"
                                class="w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100">
                            <p class="text-[10px] text-slate-500">Imagen PNG o JPG del código QR que verán los vendedores al recargar su billetera.</p>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end pt-2">
                    <button type="submit"
                        class="px-5 py-2.5 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white font-bold text-xs shadow-sm flex items-center gap-2 cursor-pointer transition">
                        <i class="fa-solid fa-floppy-disk text-emerald-400"></i>
                        <span>Guardar Configuración Financiera</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- NUEVO MONITOR INTERACTIVO DE FLUJO COD & RADAR LOGÍSTICO EN TIEMPO REAL -->
    <!-- ===================================================================== -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6"
         x-data="{
            timeframe: '7d',
            activeHub: 'SCZ',
            chartData: {
                '7d':  { label: 'Últimos 7 Días', total: 'Bs 32,450.00', growth: '+14.2%', orders: '157 órdenes', points: [38, 52, 47, 68, 74, 86, 95], days: ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] },
                '30d': { label: 'Últimos 30 Días', total: 'Bs 128,940.00', growth: '+22.8%', orders: '614 órdenes', points: [44, 58, 63, 71, 82, 89, 98], days: ['Sem 1', 'Sem 2', 'Sem 3', 'Sem 4', 'Sem 5', 'Actual', 'Proy.'] },
                '90d': { label: 'Trimestre Q4', total: 'Bs 364,200.00', growth: '+34.5%', orders: '1,840 órdenes', points: [50, 62, 74, 79, 88, 93, 100], days: ['Sep Q1', 'Sep Q2', 'Oct Q1', 'Oct Q2', 'Nov Q1', 'Nov Q2', 'Hoy'] }
            },
            hubs: {
                'SCZ': { name: 'Hub Santa Cruz (Megabodega Central)', rate: '96%', inRoute: 24, delivered: 89,SLA: '18h promedio', cod: 'Bs 14,820.00' },
                'LPZ': { name: 'Hub La Paz & El Alto', rate: '93%', inRoute: 11, delivered: 36, SLA: '24h promedio', cod: 'Bs 9,410.00' },
                'CBA': { name: 'Hub Cochabamba (Valle Central)', rate: '94%', inRoute: 7, delivered: 22, SLA: '22h promedio', cod: 'Bs 8,220.00' }
            }
         }">

        <!-- Panel Izquierdo (7 cols): Curva Interactiva de Recaudación con Selector 7D / 30D / 90D -->
        <div class="lg:col-span-7 bg-white rounded-2xl p-6 border border-slate-200/80 shadow-sm flex flex-col justify-between space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <div class="inline-flex items-center gap-1.5 text-[10px] font-extrabold uppercase tracking-wider text-[#4F46E5] bg-indigo-50 px-2.5 py-0.5 rounded-full mb-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#4F46E5] animate-ping"></span>
                        <span>Telemetría Financiera Interactiva</span>
                    </div>
                    <h3 class="text-base font-extrabold text-[#0F172A] font-heading">Curva de Recaudación COD & Liquidación QR</h3>
                </div>

                <!-- Botones Interactivos de Período -->
                <div class="inline-flex items-center bg-[#F1F5F9] p-1 rounded-xl border border-slate-200/70 self-start sm:self-auto">
                    <button @click="timeframe = '7d'"
                        :class="timeframe === '7d' ? 'bg-[#4F46E5] text-white shadow-sm' : 'text-slate-600 hover:text-[#0F172A]'"
                        class="px-3 py-1 rounded-lg text-[11px] font-bold transition">7 Días</button>
                    <button @click="timeframe = '30d'"
                        :class="timeframe === '30d' ? 'bg-[#4F46E5] text-white shadow-sm' : 'text-slate-600 hover:text-[#0F172A]'"
                        class="px-3 py-1 rounded-lg text-[11px] font-bold transition">30 Días</button>
                    <button @click="timeframe = '90d'"
                        :class="timeframe === '90d' ? 'bg-[#4F46E5] text-white shadow-sm' : 'text-slate-600 hover:text-[#0F172A]'"
                        class="px-3 py-1 rounded-lg text-[11px] font-bold transition">Trimestre</button>
                </div>
            </div>

            <!-- Métricas Dinámicas del Período Seleccionado -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 bg-[#F8FAFC] p-3.5 rounded-xl border border-slate-200/60">
                <div>
                    <span class="text-[10px] font-bold uppercase text-slate-400 block" x-text="chartData[timeframe].label"></span>
                    <span class="text-base sm:text-xl font-extrabold text-[#0F172A] font-mono" x-text="chartData[timeframe].total"></span>
                </div>
                <div>
                    <span class="text-[10px] font-bold uppercase text-slate-400 block">Crecimiento Neto</span>
                    <span class="text-base sm:text-xl font-extrabold text-[#10B981] font-mono" x-text="chartData[timeframe].growth"></span>
                </div>
                <div>
                    <span class="text-[10px] font-bold uppercase text-slate-400 block">Volumen Despachado</span>
                    <span class="text-base sm:text-xl font-extrabold text-[#4F46E5] font-heading" x-text="chartData[timeframe].orders"></span>
                </div>
            </div>

            <!-- Gráfico de Barras / Área Reactivo con Hover Individual -->
            <div class="pt-2">
                <div class="h-36 flex items-end justify-between gap-2.5 px-2 pt-6 pb-2 bg-gradient-to-b from-indigo-50/40 to-transparent rounded-xl border border-slate-100">
                    <template x-for="(val, i) in chartData[timeframe].points" :key="timeframe + '-' + i">
                        <div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end group cursor-pointer">
                            <span class="text-[10px] font-mono font-bold text-[#4F46E5] opacity-0 group-hover:opacity-100 transition-opacity -translate-y-1"
                                  x-text="val + '%'"></span>
                            <div class="w-full max-w-[38px] rounded-t-lg bg-gradient-to-t from-[#312E81] via-[#4F46E5] to-[#38BDF8] transition-all duration-500 group-hover:brightness-110 group-hover:shadow-[0_0_14px_rgba(56,189,248,0.55)]"
                                 :style="'height: ' + val + '%'"></div>
                            <span class="text-[10px] font-bold text-slate-500 group-hover:text-[#0F172A]"
                                  x-text="chartData[timeframe].days[i]"></span>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <!-- Panel Derecho (5 cols): Radar Logístico Interactivo por Megabodega (SCZ / LPZ / CBA) -->
        <div class="lg:col-span-5 bg-white rounded-2xl p-6 border border-slate-200/80 shadow-sm flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                <div>
                    <div class="inline-flex items-center gap-1.5 text-[10px] font-extrabold uppercase tracking-wider text-[#10B981] bg-emerald-50 px-2.5 py-0.5 rounded-full mb-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#10B981] animate-ping"></span>
                        <span>Radar DEX 9/9 Deptos</span>
                    </div>
                    <h3 class="text-base font-extrabold text-[#0F172A] font-heading">Estado de Megabodegas en Vivo</h3>
                </div>
                <div class="flex items-center gap-1 bg-[#F1F5F9] p-1 rounded-xl border border-slate-200/70">
                    <button @click="activeHub = 'SCZ'"
                        :class="activeHub === 'SCZ' ? 'bg-[#0F172A] text-white shadow-xs' : 'text-slate-600 hover:text-[#0F172A]'"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-extrabold transition">SCZ</button>
                    <button @click="activeHub = 'LPZ'"
                        :class="activeHub === 'LPZ' ? 'bg-[#0F172A] text-white shadow-xs' : 'text-slate-600 hover:text-[#0F172A]'"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-extrabold transition">LPZ</button>
                    <button @click="activeHub = 'CBA'"
                        :class="activeHub === 'CBA' ? 'bg-[#0F172A] text-white shadow-xs' : 'text-slate-600 hover:text-[#0F172A]'"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-extrabold transition">CBA</button>
                </div>
            </div>

            <!-- Tarjeta Dinámica del Hub Seleccionado -->
            <div class="p-4 rounded-xl bg-gradient-to-br from-[#0F172A] via-[#1E1B4B] to-[#312E81] text-white space-y-3 shadow-md">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-lg bg-white/10 border border-white/20 flex items-center justify-center text-[#38BDF8]">
                            <i class="fa-solid fa-warehouse"></i>
                        </span>
                        <div>
                            <div class="text-xs font-extrabold text-white" x-text="hubs[activeHub].name"></div>
                            <div class="text-[10px] text-indigo-200" x-text="'SLA Entrega: ' + hubs[activeHub].SLA"></div>
                        </div>
                    </div>
                    <span class="px-2.5 py-1 rounded-full bg-[#10B981]/20 border border-[#10B981]/40 text-[#10B981] font-mono font-extrabold text-xs"
                          x-text="hubs[activeHub].rate"></span>
                </div>

                <div class="grid grid-cols-3 gap-2 pt-2 border-t border-white/10 text-center">
                    <div class="bg-white/5 rounded-lg p-2">
                        <div class="text-[10px] text-indigo-200">En Reparto</div>
                        <div class="text-sm font-extrabold font-mono text-[#38BDF8]" x-text="hubs[activeHub].inRoute + ' guías'"></div>
                    </div>
                    <div class="bg-white/5 rounded-lg p-2">
                        <div class="text-[10px] text-indigo-200">Entregados</div>
                        <div class="text-sm font-extrabold font-mono text-[#10B981]" x-text="hubs[activeHub].delivered"></div>
                    </div>
                    <div class="bg-white/5 rounded-lg p-2">
                        <div class="text-[10px] text-indigo-200">Recaudo COD</div>
                        <div class="text-xs font-extrabold font-mono text-white" x-text="hubs[activeHub].cod"></div>
                    </div>
                </div>
            </div>

            <!-- Barras de Progreso Animadas por Corredor Logístico -->
            <div class="space-y-2.5 text-xs">
                <div class="space-y-1">
                    <div class="flex justify-between font-semibold">
                        <span class="text-slate-600">Eje Troncal (SCZ • LPZ • CBA)</span>
                        <span class="font-mono font-bold text-[#4F46E5]">96% Efectividad</span>
                    </div>
                    <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full bg-gradient-to-r from-[#4F46E5] to-[#38BDF8] rounded-full transition-all duration-700" style="width: 96%"></div>
                    </div>
                </div>
                <div class="space-y-1">
                    <div class="flex justify-between font-semibold">
                        <span class="text-slate-600">Sur & Valles (TJA • CHU • POT • ORU)</span>
                        <span class="font-mono font-bold text-[#10B981]">91% Efectividad</span>
                    </div>
                    <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full bg-gradient-to-r from-[#10B981] to-[#38BDF8] rounded-full transition-all duration-700" style="width: 91%"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TABLA DE PEDIDOS RECIENTES CON GESTIÓN DE ESTADO & GENERACIÓN DE MANIFIESTOS -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden space-y-0">
        
        <div class="p-6 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-slate-50/50">
            <div>
                <h2 class="text-lg font-bold text-slate-900 font-heading">
                    Pedidos Recientes Contra Entrega (COD)
                </h2>
                <p class="text-xs text-slate-500">Selecciona pedidos para emitir el manifiesto de despacho DEX Bolivia</p>
            </div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <!-- Botón Generar Manifiesto DEX por Lotes -->
                <button @click="generateManifestBatch()" :disabled="generatingManifest || selectedOrders.length === 0"
                    class="px-4 py-2 rounded-xl text-xs font-bold inline-flex items-center gap-1.5 shadow-sm transition"
                    :class="selectedOrders.length > 0 ? 'bg-[#0061f2] text-white hover:bg-amber-600' : 'bg-slate-100 text-slate-400 cursor-not-allowed'">
                    <i class="fa-solid fa-file-csv"></i>
                    <span x-show="!generatingManifest" x-text="'Generar Manifiesto DEX (' + selectedOrders.length + ')'"></span>
                    <span x-show="generatingManifest" class="flex items-center gap-1">
                        <i class="fa-solid fa-spinner animate-spin"></i> Emitiendo...
                    </span>
                </button>
                <a href="{{ url('/checkout-demo') }}" class="btn-scarlet px-4 py-2 rounded-xl text-xs font-bold inline-flex items-center gap-1.5 self-start sm:self-auto shadow-sm">
                    <i class="fa-solid fa-plus text-amber-200"></i>
                    <span>Crear Pedido Demo</span>
                </a>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-600">
                <thead class="bg-slate-50 text-[11px] uppercase font-bold text-slate-500 border-b border-slate-200 tracking-wider">
                    <tr>
                        <th class="py-3.5 px-4 w-10 text-center">
                            <input type="checkbox" @change="toggleSelectAll($event)" class="rounded border-slate-300 text-[#0061f2] focus:ring-[#0061f2]">
                        </th>
                        <th class="py-3.5 px-5">ID Pedido</th>
                        <th class="py-3.5 px-5">Cliente</th>
                        <th class="py-3.5 px-5">Fecha</th>
                        <th class="py-3.5 px-5">Estado</th>
                        <th class="py-3.5 px-5">Monto (BOB)</th>
                        <th class="py-3.5 px-5 text-right">Acciones Operativas</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @forelse($recentOrders as $order)
                        <tr class="hover:bg-slate-50/80 transition" id="order-row-{{ $order->id }}">
                            <td class="py-4 px-4 text-center">
                                <input type="checkbox" value="{{ $order->id }}" x-model="selectedOrders"
                                    class="rounded border-slate-300 text-[#0061f2] focus:ring-[#0061f2]">
                            </td>
                            <td class="py-4 px-5 font-mono font-bold text-slate-900">
                                #{{ $order->order_number }}
                            </td>
                            <td class="py-4 px-5">
                                <div class="font-bold text-slate-800">{{ $order->customer_name }}</div>
                                <div class="text-[11px] text-slate-400">{{ $order->shipping_city }}, {{ $order->shipping_department }}</div>
                            </td>
                            <td class="py-4 px-5 text-slate-500">
                                {{ $order->created_at->format('d M, Y') }}
                            </td>
                            <td class="py-4 px-5">
                                <span class="order-status-badge">
                                    @if($order->status === 'settled')
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                            <i class="fa-solid fa-check-double mr-1.5 text-emerald-600"></i> Liquidado
                                        </span>
                                    @elseif($order->status === 'delivered')
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-sky-50 text-sky-800 border border-sky-200">
                                            <i class="fa-solid fa-box mr-1.5 text-sky-600"></i> Entregado
                                        </span>
                                    @elseif(in_array($order->status, ['dispatched', 'in_transit']))
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                            <i class="fa-solid fa-truck-fast mr-1.5 text-amber-600"></i> En Tránsito DEX
                                        </span>
                                    @elseif($order->status === 'confirmed')
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-800 border border-indigo-200">
                                            <i class="fa-solid fa-check mr-1.5 text-[#4F46E5]"></i> Confirmado
                                        </span>
                                    @elseif($order->status === 'pending_confirmation')
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                            <i class="fa-solid fa-clock mr-1.5 text-amber-600"></i> Pendiente Confirmación
                                        </span>
                                    @elseif($order->status === 'failed_delivery')
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-50 text-rose-800 border border-rose-200">
                                            <i class="fa-solid fa-triangle-exclamation mr-1.5 text-rose-600"></i> Novedad / Entrega Fallida
                                        </span>
                                    @elseif($order->status === 'cancelled')
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                                            <i class="fa-solid fa-ban mr-1.5 text-slate-500"></i> Cancelado
                                        </span>
                                    @elseif($order->status === 'returned')
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-50 text-rose-800 border border-rose-200">
                                            <i class="fa-solid fa-rotate-left mr-1.5 text-rose-600"></i> Devuelto a Bodega
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-800 border border-slate-200">
                                            <i class="fa-solid fa-clock mr-1.5 text-slate-500"></i> {{ ucfirst(str_replace('_', ' ', $order->status)) }}
                                        </span>
                                    @endif
                                </span>
                            </td>
                            <td class="py-4 px-5 font-mono font-extrabold text-slate-900 text-sm">
                                Bs {{ number_format($order->total_amount_bob, 2) }}
                            </td>
                            <td class="py-4 px-5 text-right space-x-1.5">
                                <a href="{{ route('orders.label', $order->id) }}" target="_blank"
                                    class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 inline-flex items-center gap-1 transition"
                                    title="Imprimir Rótulo Térmico">
                                    <i class="fa-solid fa-barcode text-[#0061f2]"></i>
                                    <span class="hidden sm:inline">Rótulo</span>
                                </a>

                                <button @click="openModal('{{ $order->id }}', '{{ $order->order_number }}', '{{ $order->status }}')"
                                    class="btn-scarlet px-3 py-1.5 rounded-lg text-xs font-bold inline-flex items-center gap-1 shadow-sm">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                    <span>Cambiar Estado</span>
                                </button>
                                <a href="{{ url('/checkout-demo') }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 inline-block">
                                    Ver
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr class="hover:bg-slate-50 transition">
                            <td colspan="7" class="py-8 text-center text-slate-400">
                                No se encontraron pedidos registrados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>

    <!-- TABLA DE MANIFIESTOS DE DESPACHO DEX BOLIVIA (HISTORIAL & DESCARGA CSV) -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-200 flex items-center justify-between bg-slate-50/50">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-emerald-50 text-[#0061f2] border border-emerald-200 flex items-center justify-center font-bold text-sm">
                    <i class="fa-solid fa-truck-ramp-box"></i>
                </div>
                <div>
                    <h3 class="font-bold text-slate-900 font-heading text-base">Manifiestos de Carga Emitidos</h3>
                    <p class="text-xs text-slate-500">Archivos CSV formateados para DEX Bolivia y couriers nacionales</p>
                </div>
            </div>
            <span class="text-xs font-mono font-bold px-3 py-1 bg-white border border-slate-200 rounded-full text-slate-900">
                {{ $manifests->count() }} Manifiestos
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-600">
                <thead class="bg-slate-50 text-[11px] uppercase font-bold text-slate-500 border-b border-slate-200 tracking-wider">
                    <tr>
                        <th class="py-3 px-6">Código Manifiesto</th>
                        <th class="py-3 px-6">Transportadora</th>
                        <th class="py-3 px-6">Total Envíos</th>
                        <th class="py-3 px-6">Recaudo COD Total</th>
                        <th class="py-3 px-6">Fecha Emisión</th>
                        <th class="py-3 px-6 text-right">Descargar</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @forelse($manifests as $manifest)
                    <tr class="hover:bg-slate-50 transition">
                        <td class="py-3.5 px-6 font-mono font-bold text-slate-900">
                            {{ $manifest->manifest_number }}
                        </td>
                        <td class="py-3.5 px-6 font-semibold text-slate-800">
                            {{ $manifest->carrier->name ?? 'DEX Bolivia' }}
                        </td>
                        <td class="py-3.5 px-6 font-mono text-slate-700">
                            {{ $manifest->total_orders }} paquetes
                        </td>
                        <td class="py-3.5 px-6 font-mono font-extrabold text-[#0061f2]">
                            Bs {{ number_format($manifest->total_cod_amount_bob, 2) }}
                        </td>
                        <td class="py-3.5 px-6 text-slate-500">
                            {{ $manifest->created_at->format('d/m/Y H:i') }}
                        </td>
                        <td class="py-3.5 px-6 text-right">
                            <button @click="downloadManifest('{{ $manifest->id }}', '{{ $manifest->manifest_number }}')"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold bg-amber-50 hover:bg-amber-100 text-[#0061f2] border border-amber-200 inline-flex items-center gap-1.5 transition">
                                <i class="fa-solid fa-file-arrow-down"></i> CSV DEX
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="py-6 text-center text-slate-400">
                            Aún no se han generado manifiestos de despacho. Selecciona órdenes arriba y presiona "Generar Manifiesto DEX".
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL INTERACTIVO: CAMBIAR ESTADO DE PEDIDO & AUTO-LIQUIDACIÓN -->
    <div x-show="modalOpen" x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-black/60 backdrop-blur-sm flex items-center justify-center p-4">
        
        <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-5"
            @click.away="modalOpen = false">
            
            <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-red-50 text-[#0061f2] flex items-center justify-center font-bold text-sm">
                        <i class="fa-solid fa-truck-ramp-box"></i>
                    </div>
                    <div>
                        <h3 class="font-bold text-slate-900 font-heading text-sm">Gestión de Orden COD</h3>
                        <div class="text-xs text-slate-400 font-mono" x-text="'Pedido #' + currentOrderNumber"></div>
                    </div>
                </div>
                <button @click="modalOpen = false" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>

            <div class="space-y-4 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1.5">Nuevo Estado del Pedido:</label>
                    <select x-model="selectedStatus" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-slate-800 text-xs font-semibold focus:outline-none focus:border-emerald-500">
                        <option value="confirmed">Confirmado (Listo para Empaque)</option>
                        <option value="dispatched">Despachado con Transportadora DEX</option>
                        <option value="delivered">Entregado al Cliente (Auto-Liquidación COD)</option>
                        <option value="failed_delivery">Entrega Fallida / Reprogramar</option>
                        <option value="cancelled">Cancelado</option>
                    </select>
                </div>

                <div x-show="selectedStatus === 'dispatched'">
                    <label class="block font-bold text-slate-700 mb-1.5">Número de Guía DEX Bolivia:</label>
                    <input type="text" x-model="trackingNumber" placeholder="DEX-BO-20261028-XXXX"
                        class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 text-xs focus:outline-none focus:border-emerald-500">
                </div>

                <!-- Alerta cuando se selecciona Delivered -->
                <div x-show="selectedStatus === 'delivered'" class="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 space-y-1">
                    <div class="font-bold flex items-center gap-1.5 text-[11px]">
                        <i class="fa-solid fa-coins text-emerald-600"></i> Auto-Liquidación Financiera
                    </div>
                    <p class="text-[10px] text-emerald-700 leading-relaxed">
                        Al marcar como entregado, el recaudo COD se registra como cobrado. Las ganancias se acreditarán automáticamente a la billetera del dropshipper y los costos al proveedor.
                    </p>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1.5">Notas Operativas (opcional):</label>
                    <textarea x-model="notes" rows="2" placeholder="Observaciones de entrega o guía de transporte..."
                        class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-slate-800 text-xs focus:outline-none focus:border-emerald-500"></textarea>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button @click="modalOpen = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100">
                    Cancelar
                </button>
                <button @click="submitStatusUpdate()" :disabled="submitting"
                    class="btn-scarlet px-5 py-2 rounded-xl text-xs font-bold flex items-center gap-2 shadow-sm">
                    <span x-show="!submitting">Guardar y Actualizar</span>
                    <span x-show="submitting" class="flex items-center gap-1.5">
                        <i class="fa-solid fa-spinner animate-spin"></i> Actualizando...
                    </span>
                </button>
            </div>

        </div>

    </div>

    <!-- SECCIÓN MÓDULOS AVANZADOS: INVENTARIO, CRM Y NOTIFICACIONES -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- MÓDULO 1: Transferencias de Inventario Interdepartamentales -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-sm space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-800 border border-emerald-200/80 flex items-center justify-center text-xs">
                        <i class="fa-solid fa-boxes-stacked"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wide">Inventario & Bodegas</h2>
                        <p class="text-[11px] text-slate-500">Asignación multi-almacén y traslados interdepartamentales</p>
                    </div>
                </div>
            </div>

            <!-- Gestor Rápido Multi-Almacén (Admin asigna/reasigna cualquier producto sin duplicar imágenes) -->
            <div class="p-3.5 rounded-xl bg-indigo-50/70 border border-indigo-200 space-y-2.5 text-xs"
                 x-data="{ assignProductId: '' }">
                <div class="font-bold text-indigo-950 flex items-center justify-between gap-1.5 flex-wrap">
                    <span class="flex items-center gap-1.5">
                        <i class="fa-solid fa-warehouse text-indigo-600"></i>
                        <span>Asignar / Reasignar Producto a Almacenes</span>
                    </span>
                    <form action="{{ route('admin.deduplicate-products') }}" method="POST" class="inline"
                          onsubmit="return confirm('¿Consolidar productos duplicados en el catálogo? Se conservará 1 solo producto con 1 sola imagen y se reunirán todos sus almacenes, stock y pedidos sin pérdida de datos.');">
                        @csrf
                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 text-[10px] font-bold cursor-pointer transition inline-flex items-center gap-1">
                            <i class="fa-solid fa-object-group"></i> Unificar Duplicados
                        </button>
                    </form>
                </div>
                <p class="text-[10px] text-indigo-900/80 leading-snug">
                    Selecciona un producto ya creado para distribuirlo en múltiples almacenes o mover su stock sin duplicar ficha ni imágenes.
                </p>
                <div class="flex items-center gap-2">
                    <select x-model="assignProductId" class="flex-1 bg-white border border-indigo-200 rounded-lg p-2 text-xs text-slate-800 focus:outline-none focus:border-indigo-500">
                        <option value="">Selecciona producto del catálogo...</option>
                        @foreach($products as $prod)
                            <option value="{{ $prod->id }}">{{ $prod->name }} ({{ $prod->sku }}) — {{ $prod->warehouseInventories->count() }} alm.</option>
                        @endforeach
                    </select>
                    <button type="button"
                        :disabled="!assignProductId"
                        @click="$dispatch('open-product-warehouses-modal', { productId: assignProductId })"
                        class="px-3 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-xs cursor-pointer disabled:opacity-50 shrink-0 transition inline-flex items-center gap-1.5">
                        <i class="fa-solid fa-sliders"></i>
                        <span>Gestionar</span>
                    </button>
                </div>
            </div>

            <!-- Mini formulario de transferencia -->
            <form @submit.prevent="submitStockTransfer()" class="space-y-3 text-xs bg-slate-50/70 p-3.5 rounded-xl border border-slate-200">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Producto:</label>
                    <select x-model="transferForm.product_id" required class="w-full bg-white border border-slate-200 rounded-lg p-2 text-slate-800 focus:outline-none focus:border-emerald-500">
                        <option value="">Selecciona producto...</option>
                        @foreach($products as $prod)
                            <option value="{{ $prod->id }}">{{ $prod->name }} ({{ $prod->sku }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Origen:</label>
                        <select x-model="transferForm.from_warehouse_id" required class="w-full bg-white border border-slate-200 rounded-lg p-2 text-slate-800 focus:outline-none focus:border-emerald-500">
                            <option value="">Origen...</option>
                            @foreach($warehouses as $wh)
                                <option value="{{ $wh->id }}">{{ $wh->name }} ({{ $wh->department }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Destino:</label>
                        <select x-model="transferForm.to_warehouse_id" required class="w-full bg-white border border-slate-200 rounded-lg p-2 text-slate-800 focus:outline-none focus:border-emerald-500">
                            <option value="">Destino...</option>
                            @foreach($warehouses as $wh)
                                <option value="{{ $wh->id }}">{{ $wh->name }} ({{ $wh->department }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <div class="w-1/2">
                        <label class="block font-bold text-slate-700 mb-1">Cantidad:</label>
                        <input type="number" min="1" x-model="transferForm.quantity" required placeholder="Ej: 20"
                            class="w-full bg-white border border-slate-200 rounded-lg p-2 text-slate-800 focus:outline-none focus:border-emerald-500">
                    </div>
                    <div class="w-1/2 pt-4">
                        <button type="submit" :disabled="transferring"
                            class="w-full btn-scarlet py-2 rounded-lg text-xs font-bold shadow-sm flex items-center justify-center gap-1.5">
                            <i class="fa-solid fa-arrow-right-arrow-left"></i>
                            <span x-show="!transferring">Transferir</span>
                            <span x-show="transferring">Enviando...</span>
                        </button>
                    </div>
                </div>
            </form>

            <!-- Historial de transferencias -->
            <div class="space-y-2">
                <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Últimos Traslados</span>
                @forelse($stockTransfers as $st)
                    <div class="p-2.5 rounded-lg border border-slate-100 bg-white text-xs flex items-center justify-between shadow-xs">
                        <div>
                            <div class="font-bold text-slate-800">{{ $st->product?->name ?? 'Producto' }}</div>
                            <div class="text-[10px] text-slate-500">
                                {{ $st->fromWarehouse?->department ?? 'Origen' }} <i class="fa-solid fa-arrow-right text-[#0061f2] text-[9px]"></i> {{ $st->toWarehouse?->department ?? 'Destino' }}
                            </div>
                        </div>
                        <div class="text-right">
                            <span class="font-black text-slate-900">+{{ $st->quantity }} u.</span>
                            <div class="text-[9px] text-emerald-600 font-bold uppercase">{{ $st->status }}</div>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-slate-400 italic">No hay transferencias recientes registradas.</p>
                @endforelse
            </div>
        </div>

        <!-- MÓDULO 4: Clientes CRM (Segmentación & Valor) -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-sm space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-xl bg-emerald-50 text-[#0061f2] border border-emerald-200 flex items-center justify-center text-xs">
                        <i class="fa-solid fa-users"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wide">CRM Clientes COD</h2>
                        <p class="text-[11px] text-slate-500">Historial y segmentación</p>
                    </div>
                </div>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">
                    {{ $customers->count() }} registrados
                </span>
            </div>

            <div class="space-y-2.5">
                @forelse($customers as $cust)
                    <div class="p-3 rounded-xl border border-slate-100 bg-slate-50/50 hover:bg-white hover:border-amber-300 transition text-xs flex items-center justify-between">
                        <div class="space-y-0.5">
                            <div class="font-bold text-slate-800 flex items-center gap-1.5">
                                <span>{{ $cust->full_name }}</span>
                                <span class="text-[9px] px-1.5 py-0.2 rounded font-black uppercase
                                    @if($cust->customer_segment === 'vip') bg-amber-100 text-amber-800
                                    @elseif($cust->customer_segment === 'regular') bg-blue-100 text-blue-800
                                    @elseif($cust->customer_segment === 'at_risk') bg-red-100 text-red-800
                                    @else bg-slate-200 text-slate-700 @endif">
                                    {{ $cust->customer_segment }}
                                </span>
                            </div>
                            <div class="text-[11px] text-slate-500 flex items-center gap-2">
                                <span><i class="fa-brands fa-whatsapp text-emerald-600"></i> {{ $cust->phone }}</span>
                                <span>•</span>
                                <span>{{ $cust->city ?? 'Bolivia' }}</span>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="font-black text-slate-900">Bs {{ number_format($cust->total_spent_bob, 2) }}</div>
                            <div class="text-[10px] text-slate-500">{{ $cust->completed_orders }} pedidos</div>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-slate-400 italic">No hay clientes sincronizados en el CRM aún.</p>
                @endforelse
            </div>
        </div>

        <!-- MÓDULO 3: Centro de Notificaciones & Auditoría -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-sm space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-950 border border-emerald-200/80 flex items-center justify-center text-xs">
                        <i class="fa-solid fa-bell"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wide">Notificaciones</h2>
                        <p class="text-[11px] text-slate-500">Eventos de pedidos y WhatsApp</p>
                    </div>
                </div>
            </div>

            <div class="space-y-2.5">
                @forelse($notifications as $notif)
                    <div class="p-3 rounded-xl border border-slate-100 bg-slate-50/50 text-xs space-y-1">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-slate-800 flex items-center gap-1.5">
                                <i class="fa-brands fa-whatsapp text-emerald-600"></i>
                                <span>{{ $notif->event_type }}</span>
                            </span>
                            <span class="text-[10px] text-slate-400">{{ $notif->created_at->diffForHumans() }}</span>
                        </div>
                        <p class="text-[11px] text-slate-600 leading-snug">{{ $notif->body }}</p>
                        <div class="text-[10px] text-slate-500 flex items-center justify-between pt-1 border-t border-slate-100">
                            <span>Destino: {{ $notif->recipient }}</span>
                            <span class="text-emerald-600 font-bold uppercase">{{ $notif->status }}</span>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-slate-400 italic">No hay notificaciones emitidas recientemente.</p>
                @endforelse
            </div>
        </div>

    </div>

    <!-- SECCIÓN: GESTIÓN DE USUARIOS DE LA PLATAFORMA (PROVEEDORES, VENDEDORES, AGENTES) -->
    <div id="seccion-usuarios" class="bg-white rounded-2xl p-6 border border-slate-200 shadow-sm space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-100">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-950 border border-emerald-200/80 flex items-center justify-center text-sm">
                    <i class="fa-solid fa-user-gear"></i>
                </div>
                <div>
                    <h2 class="text-base font-bold text-slate-900 font-heading">Gestión de Usuarios & Cuentas</h2>
                    <p class="text-xs text-slate-500">Control de acceso, roles mayoristas y dropshippers en Bolivia</p>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-wrap self-start sm:self-auto">
                <button type="button" @click.stop="openCreateProviderModal()"
                    class="px-4 py-2 rounded-xl text-xs font-bold bg-amber-500 hover:bg-amber-400 text-slate-950 flex items-center gap-2 shadow-sm cursor-pointer">
                    <i class="fa-solid fa-warehouse"></i>
                    <span>Crear Proveedor</span>
                </button>
                <button type="button" @click.stop="openCreateUserModal('dropshipper')"
                    class="btn-scarlet px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-2 shadow-sm cursor-pointer">
                    <i class="fa-solid fa-user-plus"></i>
                    <span>Crear Nuevo Usuario</span>
                </button>
            </div>
        </div>

        <!-- Tabla de Usuarios -->
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-500 font-bold border-b border-slate-200">
                        <th class="p-3">Nombre & Correo</th>
                        <th class="p-3">Rol en Bolidrop</th>
                        <th class="p-3">Documento (CI/NIT)</th>
                        <th class="p-3">Ubicación</th>
                        <th class="p-3">Estado</th>
                        <th class="p-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($users as $u)
                        <tr class="hover:bg-slate-50/60 transition">
                            <td class="p-3">
                                <div class="font-bold text-slate-800">{{ $u->name }}</div>
                                <div class="text-[11px] text-slate-500">{{ $u->email }}</div>
                                @if($u->company_or_store_name)
                                    <div class="text-[10px] text-slate-400 italic">{{ $u->company_or_store_name }}</div>
                                @endif
                            </td>
                            <td class="p-3">
                                @if($u->role === 'tenant_admin')
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-950">Administrador</span>
                                @elseif($u->role === 'provider')
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-[#0061f2]">Proveedor Mayorista</span>
                                @elseif($u->role === 'dropshipper')
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">Dropshipper</span>
                                @elseif($u->role === 'carrier_agent')
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800">Courier DEX</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700">{{ $u->role }}</span>
                                @endif
                            </td>
                            <td class="p-3 text-slate-600 font-medium">
                                {{ $u->document_id ?? 'Sin documento' }}
                            </td>
                            <td class="p-3 text-slate-600">
                                <div>{{ $u->city ?? 'N/D' }}</div>
                                <div class="text-[10px] text-slate-400">{{ $u->department ?? 'Bolivia' }}</div>
                            </td>
                            <td class="p-3">
                                @if($u->is_active)
                                    <span class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-600">
                                        <i class="fa-solid fa-circle text-[6px]"></i> Activo
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 text-[11px] font-bold text-rose-600">
                                        <i class="fa-solid fa-circle text-[6px]"></i> Suspendido
                                    </span>
                                @endif
                            </td>
                            <td class="p-3 text-right">
                                <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                    @if($u->role === 'provider')
                                        <a href="{{ url('/panel/proveedor?provider_id=' . $u->id) }}" target="_blank"
                                            class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-amber-50 hover:bg-amber-100 text-[#0061f2] border border-amber-200 transition inline-flex items-center gap-1 shadow-2xs"
                                            title="Inspeccionar Megabodega de este Proveedor">
                                            <i class="fa-solid fa-warehouse"></i> Panel
                                        </a>
                                    @elseif($u->role === 'dropshipper')
                                        <a href="{{ url('/panel/dropshipper?dropshipper_id=' . $u->id) }}" target="_blank"
                                            class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 transition inline-flex items-center gap-1 shadow-2xs"
                                            title="Inspeccionar Tienda, Pedidos y Billetera de este Dropshipper">
                                            <i class="fa-solid fa-store"></i> Panel
                                        </a>
                                    @elseif($u->role === 'carrier_agent' || $u->role === 'carrier')
                                        <a href="{{ url('/panel/carrier') }}" target="_blank"
                                            class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-blue-50 hover:bg-blue-100 text-blue-800 border border-blue-200 transition inline-flex items-center gap-1 shadow-2xs"
                                            title="Ver Hoja de Ruta DEX">
                                            <i class="fa-solid fa-truck-fast"></i> Ruta
                                        </a>
                                        <a href="{{ url('/panel/carrier/reportes') }}" target="_blank"
                                            class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-purple-50 hover:bg-purple-100 text-purple-800 border border-purple-200 transition inline-flex items-center gap-1 shadow-2xs"
                                            title="Ver Reportes DEX">
                                            <i class="fa-solid fa-chart-pie"></i> Reportes
                                        </a>
                                    @endif

                                    @if($u->id !== $admin->id)
                                        <button @click="toggleUserStatus('{{ $u->id }}', '{{ addslashes($u->name) }}', {{ $u->is_active ? 'true' : 'false' }})"
                                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold border transition
                                            {{ $u->is_active ? 'border-red-200 text-red-700 hover:bg-red-50' : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' }}">
                                            {{ $u->is_active ? 'Suspender' : 'Reactivar' }}
                                        </button>
                                    @else
                                        <span class="text-[11px] text-slate-400 italic">Tu cuenta</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- MODAL: REGISTRAR / CREAR NUEVO USUARIO & PROVEEDOR                     -->
    <!-- ===================================================================== -->
    <template x-teleport="body">
    <div x-show="userModalOpen" x-cloak
        class="fixed inset-0 z-[120] overflow-y-auto bg-black/75 backdrop-blur-sm flex items-center justify-center p-3 sm:p-5"
        @click.self="userModalOpen = false">

        <div class="bg-white rounded-3xl max-w-xl w-full p-6 sm:p-7 shadow-2xl border border-slate-200 space-y-4 my-auto relative max-h-[92vh] overflow-y-auto">

            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl flex items-center justify-center text-base shadow-xs"
                         :class="newUserForm.role === 'provider' ? 'bg-amber-100 text-amber-700' : (newUserForm.role === 'dropshipper' ? 'bg-emerald-100 text-emerald-700' : 'bg-indigo-100 text-indigo-700')">
                        <i class="fa-solid" :class="newUserForm.role === 'provider' ? 'fa-warehouse' : (newUserForm.role === 'dropshipper' ? 'fa-store' : 'fa-user-plus')"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-extrabold text-slate-900 font-heading"
                            x-text="newUserForm.role === 'provider' ? 'Registrar Proveedor Mayorista' : (newUserForm.role === 'dropshipper' ? 'Registrar Nuevo Dropshipper' : 'Registrar Nuevo Usuario')">
                        </h3>
                        <p class="text-xs text-slate-500">Alta de cuenta oficial y activación de billetera virtual en Bolivia.</p>
                    </div>
                </div>
                <button type="button" @click="userModalOpen = false" class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-400 hover:text-slate-600 flex items-center justify-center transition cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <form @submit.prevent="submitCreateUser()" class="space-y-3.5 text-xs">
                <div>
                    <label class="block font-bold text-slate-800 mb-1">
                        <span x-text="newUserForm.role === 'provider' ? 'Razón Social / Nombre Comercial:' : 'Nombre Completo o Titular:'"></span>
                        <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" x-model="newUserForm.name" required
                        :placeholder="newUserForm.role === 'provider' ? 'Ej: Importadora Oriental Mayorista S.R.L.' : 'Ej: Juan Carlos Pérez'"
                        class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-slate-800 font-bold focus:bg-white focus:outline-none focus:border-indigo-500">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Correo Electrónico (Login): <span class="text-rose-500">*</span></label>
                        <input type="email" x-model="newUserForm.email" required placeholder="correo@bolidrop.bo"
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-slate-800 focus:bg-white focus:outline-none focus:border-indigo-500">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Contraseña Inicial: <span class="text-rose-500">*</span></label>
                        <input type="password" x-model="newUserForm.password" required placeholder="Mínimo 8 caracteres"
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-slate-800 font-mono focus:bg-white focus:outline-none focus:border-indigo-500">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Rol en la Plataforma: <span class="text-rose-500">*</span></label>
                        <select x-model="newUserForm.role" required
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-slate-800 font-bold focus:bg-white focus:outline-none focus:border-indigo-500">
                            <option value="provider">Proveedor Mayorista (Megabodega)</option>
                            <option value="dropshipper">Dropshipper (Vendedor COD)</option>
                            <option value="carrier_agent">Agente Logístico (DEX Bolivia)</option>
                            <option value="tenant_admin">Administrador Secundario</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">NIT / Carnet de Identidad (CI): <span class="text-rose-500">*</span></label>
                        <input type="text" x-model="newUserForm.document_id" required placeholder="Ej: 1029384019 o 5432101 SC"
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-slate-800 font-mono font-bold focus:bg-white focus:outline-none focus:border-indigo-500">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Teléfono / WhatsApp (+591): <span class="text-rose-500">*</span></label>
                        <input type="text" x-model="newUserForm.phone" required placeholder="Ej: +591 71234567"
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-slate-800 font-mono focus:bg-white focus:outline-none focus:border-indigo-500">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Nombre Comercial / Megabodega: (opcional)</label>
                        <input type="text" x-model="newUserForm.company_or_store_name"
                            :placeholder="newUserForm.role === 'provider' ? 'Ej: Megabodega Santa Cruz S.A.' : 'Ej: Mi Tienda Virtual'"
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-slate-800 focus:bg-white focus:outline-none focus:border-indigo-500">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Departamento: <span class="text-rose-500">*</span></label>
                        <select x-model="newUserForm.department" required
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-slate-800 font-semibold focus:bg-white focus:outline-none focus:border-indigo-500">
                            <option value="Santa Cruz">Santa Cruz</option>
                            <option value="La Paz">La Paz</option>
                            <option value="Cochabamba">Cochabamba</option>
                            <option value="Oruro">Oruro</option>
                            <option value="Potosí">Potosí</option>
                            <option value="Chuquisaca">Chuquisaca</option>
                            <option value="Tarija">Tarija</option>
                            <option value="Beni">Beni</option>
                            <option value="Pando">Pando</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Ciudad / Municipio: <span class="text-rose-500">*</span></label>
                        <input type="text" x-model="newUserForm.city" required placeholder="Ej: Santa Cruz de la Sierra"
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-slate-800 focus:bg-white focus:outline-none focus:border-indigo-500">
                    </div>
                </div>

                <div class="p-3 bg-amber-50 rounded-xl border border-amber-200 text-amber-900 text-[11px] leading-snug flex items-start gap-2"
                     x-show="newUserForm.role === 'provider'">
                    <i class="fa-solid fa-circle-info text-amber-600 mt-0.5 shrink-0"></i>
                    <span>Al registrar el proveedor mayorista, se creará automáticamente su megabodega y su <strong>Billetera en BOB</strong> para liquidaciones de ventas COD.</span>
                </div>

                <div class="p-3 bg-emerald-50 rounded-xl border border-emerald-200 text-emerald-900 text-[11px] leading-snug flex items-start gap-2"
                     x-show="newUserForm.role === 'dropshipper'">
                    <i class="fa-solid fa-circle-info text-emerald-600 mt-0.5 shrink-0"></i>
                    <span>Al registrar el vendedor dropshipper, se creará automáticamente su tienda virtual y su <strong>Billetera en BOB</strong> para ganancias de ventas COD.</span>
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="userModalOpen = false"
                        class="px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 cursor-pointer">
                        Cancelar
                    </button>
                    <button type="submit" :disabled="creatingUser"
                        class="btn-scarlet px-5 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 shadow-md cursor-pointer">
                        <i class="fa-solid fa-check"></i>
                        <span x-show="!creatingUser" x-text="newUserForm.role === 'provider' ? 'Registrar Proveedor' : (newUserForm.role === 'dropshipper' ? 'Registrar Vendedor' : 'Crear Usuario')"></span>
                        <span x-show="creatingUser">Registrando...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    </template>

</div>

<script>
function adminDashboard() {
    return {
        modalOpen: false,
        currentOrderId: '',
        currentOrderNumber: '',
        selectedStatus: 'confirmed',
        trackingNumber: '',
        notes: '',
        submitting: false,
        generatingManifest: false,
        selectedOrders: [],
        allOrderIds: @json($recentOrders->pluck('id')),
        carrierId: '{{ $carriers->first()?->id ?? "" }}',
        toast: { show: false, message: '', type: 'success' },
        userModalOpen: false,
        creatingUser: false,
        newUserForm: {
            name: '',
            email: '',
            password: '',
            role: 'dropshipper',
            document_id: '',
            phone: '+591 ',
            company_or_store_name: '',
            department: 'Santa Cruz',
            city: 'Santa Cruz de la Sierra'
        },

        init() {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('open_modal') === 'provider' || window.location.hash === '#crear-proveedor') {
                this.openCreateProviderModal();
            } else if (urlParams.get('open_modal') === 'dropshipper' || window.location.hash === '#crear-dropshipper' || window.location.hash === '#crear-vendedor') {
                this.openCreateDropshipperModal();
            }
        },

        openCreateProviderModal() {
            this.newUserForm.role = 'provider';
            this.newUserForm.name = '';
            this.newUserForm.email = '';
            this.newUserForm.password = '';
            this.newUserForm.document_id = '';
            this.newUserForm.phone = '+591 ';
            this.newUserForm.company_or_store_name = '';
            this.newUserForm.department = 'Santa Cruz';
            this.newUserForm.city = 'Santa Cruz de la Sierra';
            this.userModalOpen = true;
        },

        openCreateDropshipperModal() {
            this.newUserForm.role = 'dropshipper';
            this.newUserForm.name = '';
            this.newUserForm.email = '';
            this.newUserForm.password = '';
            this.newUserForm.document_id = '';
            this.newUserForm.phone = '+591 ';
            this.newUserForm.company_or_store_name = '';
            this.newUserForm.department = 'Santa Cruz';
            this.newUserForm.city = 'Santa Cruz de la Sierra';
            this.userModalOpen = true;
        },

        openCreateUserModal(role = 'dropshipper') {
            this.newUserForm.role = role;
            this.newUserForm.name = '';
            this.newUserForm.email = '';
            this.newUserForm.password = '';
            this.newUserForm.document_id = '';
            this.newUserForm.phone = '+591 ';
            this.newUserForm.company_or_store_name = '';
            this.newUserForm.department = 'Santa Cruz';
            this.newUserForm.city = 'Santa Cruz de la Sierra';
            this.userModalOpen = true;
        },

        async submitCreateUser() {
            this.creatingUser = true;
            try {
                const token = await this.getAdminToken();
                const res = await fetch('/api/v1/admin/users', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'Authorization': `Bearer ${token}`
                    },
                    body: JSON.stringify(this.newUserForm)
                });

                const data = await res.json();
                if (res.ok && data.status === 'success') {
                    if (this.newUserForm.role === 'provider' && data.data && data.data.id) {
                        this.showToast('Proveedor registrado exitosamente. Redirigiendo a su megabodega...', 'success');
                        this.userModalOpen = false;
                        setTimeout(() => {
                            window.location.href = '{{ url("/panel/proveedor") }}?provider_id=' + data.data.id;
                        }, 900);
                    } else if (this.newUserForm.role === 'dropshipper' && data.data && data.data.id) {
                        this.showToast('Vendedor dropshipper registrado exitosamente. Redirigiendo a su tienda...', 'success');
                        this.userModalOpen = false;
                        setTimeout(() => {
                            window.location.href = '{{ url("/panel/dropshipper") }}?dropshipper_id=' + data.data.id;
                        }, 900);
                    } else {
                        this.showToast('Usuario creado exitosamente.', 'success');
                        this.userModalOpen = false;
                        setTimeout(() => { window.location.reload(); }, 1200);
                    }
                } else {
                    this.showToast(data.message || 'Error al crear usuario.', 'error');
                }
            } catch (err) {
                this.showToast('Error de conexión al registrar usuario.', 'error');
            } finally {
                this.creatingUser = false;
            }
        },

        async toggleUserStatus(userId, userName = 'este usuario', isActive = true) {
            const action = isActive ? 'suspender' : 'reactivar';
            const actionTitle = isActive ? 'Suspender Cuenta de Usuario' : 'Reactivar Cuenta de Usuario';
            const actionType = isActive ? 'danger' : 'success';
            const actionBtn = isActive ? 'Sí, suspender acceso' : 'Sí, reactivar cuenta';

            const ok = await window.$confirm(`¿Estás seguro de que deseas ${action} la cuenta de "${userName}"? ${isActive ? 'El usuario perderá acceso inmediato a la plataforma.' : 'El usuario podrá volver a operar normalmente.'}`, {
                title: actionTitle,
                type: actionType,
                confirmText: actionBtn,
                cancelText: 'Cancelar'
            });
            if (!ok) return;

            try {
                const token = await this.getAdminToken();
                const res = await fetch(`/api/v1/admin/users/${userId}/toggle-status`, {
                    method: 'PATCH',
                    headers: {
                        'Accept': 'application/json',
                        'Authorization': `Bearer ${token}`
                    }
                });

                const data = await res.json();
                if (res.ok && data.status === 'success') {
                    window.$toast(data.message, 'success', 'Usuario Actualizado');
                    setTimeout(() => { window.location.reload(); }, 900);
                } else {
                    await window.$alert(data.message || 'Error al actualizar usuario.', {
                        title: 'Error de Gestión',
                        type: 'danger',
                        buttonText: 'Entendido'
                    });
                }
            } catch (e) {
                await window.$alert('Error de red al actualizar estado del usuario: ' + (e.message || e), {
                    title: 'Error de Conexión',
                    type: 'danger',
                    buttonText: 'Entendido'
                });
            }
        },

        transferring: false,
        transferForm: {
            product_id: '',
            from_warehouse_id: '',
            to_warehouse_id: '',
            quantity: 10
        },

        async submitStockTransfer() {
            if (!this.transferForm.product_id || !this.transferForm.from_warehouse_id || !this.transferForm.to_warehouse_id) {
                this.showToast('Completa todos los campos de transferencia.', 'error');
                return;
            }
            if (this.transferForm.from_warehouse_id === this.transferForm.to_warehouse_id) {
                this.showToast('El almacén de origen y destino no pueden ser el mismo.', 'error');
                return;
            }

            this.transferring = true;
            try {
                const token = await this.getAdminToken();
                const res = await fetch('/api/v1/inventory/transfer', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'Authorization': `Bearer ${token}`
                    },
                    body: JSON.stringify(this.transferForm)
                });

                const data = await res.json();
                if (res.ok && data.status === 'success') {
                    this.showToast('Transferencia completada con éxito.', 'success');
                    setTimeout(() => { window.location.reload(); }, 1200);
                } else {
                    this.showToast(data.message || 'Error al procesar transferencia.', 'error');
                }
            } catch (e) {
                this.showToast('Error de conexión al transferir inventario.', 'error');
            } finally {
                this.transferring = false;
            }
        },

        toggleSelectAll(e) {
            if (e.target.checked) {
                this.selectedOrders = [...this.allOrderIds];
            } else {
                this.selectedOrders = [];
            }
        },

        openModal(orderId, orderNumber, currentStatus) {
            this.currentOrderId = orderId;
            this.currentOrderNumber = orderNumber;
            this.selectedStatus = currentStatus === 'pending_confirmation' ? 'confirmed' : currentStatus;
            this.trackingNumber = 'DEX-BO-' + orderNumber;
            this.notes = '';
            this.modalOpen = true;
        },

        showToast(message, type = 'success') {
            this.toast.message = message;
            this.toast.type = type;
            this.toast.show = true;
            setTimeout(() => { this.toast.show = false; }, 5000);
        },

        async getAdminToken() {
            return '{{ $apiToken ?? "" }}';
        },

        async submitStatusUpdate() {
            if (!this.currentOrderId) return;
            this.submitting = true;

            try {
                const token = await this.getAdminToken();

                const response = await fetch(`/api/v1/orders/${this.currentOrderId}/status`, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'Authorization': `Bearer ${token}`
                    },
                    body: JSON.stringify({
                        status: this.selectedStatus,
                        tracking_number: this.trackingNumber,
                        notes: this.notes
                    })
                });

                const result = await response.json();

                if (response.ok && result.status === 'success') {
                    this.showToast(result.message || 'Estado actualizado correctamente.', 'success');
                    this.modalOpen = false;
                    setTimeout(() => { window.location.reload(); }, 1200);
                } else {
                    this.showToast(result.message || 'Error al actualizar estado.', 'error');
                }
            } catch (err) {
                this.showToast('Error de conexión con el servidor.', 'error');
            } finally {
                this.submitting = false;
            }
        },

        async generateManifestBatch() {
            if (this.selectedOrders.length === 0) return;
            this.generatingManifest = true;

            try {
                const token = await this.getAdminToken();

                const response = await fetch('/api/v1/manifests', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'Authorization': `Bearer ${token}`
                    },
                    body: JSON.stringify({
                        carrier_id: this.carrierId,
                        order_ids: this.selectedOrders,
                        notes: 'Despacho masivo generado desde Panel Admin'
                    })
                });

                const result = await response.json();

                if (response.ok && result.status === 'success') {
                    this.showToast('Manifiesto DEX creado exitosamente. Descargando CSV...', 'success');
                    const manifestId = result.data.id;
                    await this.downloadManifest(manifestId, result.data.manifest_number);
                    setTimeout(() => { window.location.reload(); }, 1500);
                } else {
                    this.showToast(result.message || 'Error al generar manifiesto.', 'error');
                }
            } catch (err) {
                this.showToast('Error al conectar con la API de manifiestos.', 'error');
            } finally {
                this.generatingManifest = false;
            }
        },

        async downloadManifest(manifestId, manifestNumber) {
            try {
                const token = await this.getAdminToken();
                const res = await fetch(`/api/v1/manifests/${manifestId}/download`, {
                    headers: { 'Authorization': `Bearer ${token}` }
                });

                if (!res.ok) throw new Error('Error al descargar archivo');

                const blob = await res.blob();
                const url = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = `manifiesto_${manifestNumber || manifestId}.csv`;
                document.body.appendChild(a);
                a.click();
                a.remove();
                window.URL.revokeObjectURL(url);
            } catch (err) {
                this.showToast('No se pudo descargar el archivo CSV.', 'error');
            }
        }
    }
}
</script>

<x-product-warehouse-manager-modal />
@endsection



