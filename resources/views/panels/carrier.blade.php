@extends('layouts.app')

@section('title', 'Panel DEX Bolivia Express | Ruta & Novedades COD')

@section('content')
<div class="space-y-6" x-data="carrierPanelApp()">

    @if($isAdmin ?? false)
    <!-- BARRA DE AUDITORÍA & CONTROL ADMINISTRATIVO GLOBAL -->
    <div class="bg-gradient-to-r from-sky-950 via-slate-900 to-sky-950 border border-sky-500/40 rounded-2xl p-4 text-white shadow-lg flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-sky-500/20 text-sky-300 border border-sky-500/40 flex items-center justify-center font-bold text-sm">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <div>
                <div class="text-xs font-bold text-sky-300 uppercase tracking-wider flex items-center gap-2">
                    <span>Modo Supervisión y Control Administrativo</span>
                    <span class="px-2 py-0.5 rounded-full text-[9px] bg-sky-400 text-slate-950 font-extrabold">SUPER ADMIN</span>
                </div>
                <div class="text-xs text-slate-200">
                    Supervisando logística, ruta de reparto y recaudo COD de: <strong class="text-white">{{ $carrierUser?->name ?? 'DEX Express' }}</strong>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-3 flex-wrap">
            <a href="{{ route('carrier.reportes') }}" class="px-3.5 py-1.5 rounded-xl bg-sky-600/50 hover:bg-sky-500/50 border border-sky-400/40 text-xs font-bold text-white transition inline-flex items-center gap-1.5">
                <i class="fa-solid fa-chart-line text-amber-200"></i> Reportes DEX
            </a>
            <a href="{{ url('/panel/admin') }}" class="px-3.5 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-xs font-bold text-white transition inline-flex items-center gap-1.5">
                <i class="fa-solid fa-arrow-left"></i> Volver a Panel Admin
            </a>
        </div>
    </div>
    @endif

    <!-- Toast Notification -->
    <div x-show="toast.show" x-cloak
        class="fixed bottom-6 right-6 z-50 px-5 py-3.5 rounded-2xl shadow-xl text-sm font-semibold flex items-center gap-3 transition"
        :class="toast.type === 'success' ? 'bg-emerald-600 text-white' : 'bg-[#0061f2] text-white'">
        <i class="fa-solid" :class="toast.type === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation'"></i>
        <span x-text="toast.message"></span>
    </div>

    <x-page-header
        title="DEX Bolivia Express — Ruta COD"
        subtitle="Gestión de paquetes en calle, confirmación de entregas en efectivo/QR y resolución inmediata de novedades."
        icon="fa-solid fa-truck-fast"
        badge="Módulo de Última Milla & Call Center">
        <x-slot:actions>
            <button @click="openRendicionModal()"
                class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-700 hover:from-indigo-500 hover:to-indigo-600 border border-indigo-400/40 text-white text-xs font-bold flex items-center gap-2 shadow-sm transition cursor-pointer">
                <i class="fa-solid fa-receipt text-amber-300"></i>
                <span>Rendir Caja de Recaudos ({{ $deliveredOrdersToSettle->count() }})</span>
            </button>
            <a href="{{ route('carrier.reportes') }}"
                class="px-4 py-2 rounded-xl bg-emerald-600/90 hover:bg-emerald-500 border border-emerald-400/30 text-white text-xs font-bold flex items-center gap-2 shadow-sm transition">
                <i class="fa-solid fa-chart-pie text-amber-200"></i>
                <span>Reportes &amp; Métricas</span>
            </a>
            <span class="px-3.5 py-2 rounded-xl bg-white/15 border border-white/25 text-white text-xs font-bold flex items-center gap-2">
                <i class="fa-solid fa-motorcycle text-emerald-300"></i>
                <span>Agente: {{ $carrierUser->name ?? 'Repartidor Central' }}</span>
            </span>
        </x-slot:actions>
    </x-page-header>

    <!-- 4 Métricas de Despacho (Stripe & Linear Executive Overlap) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 !-mt-14 relative z-10">
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm border-l-4 border-l-[#0F172A] space-y-2 interactive-card">
            <div class="flex items-center justify-between text-slate-500 text-xs font-semibold">
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">En Ruta Hoy</span>
                <div class="w-9 h-9 rounded-xl bg-slate-100 text-[#0F172A] border border-slate-200/80 flex items-center justify-center text-sm font-bold">
                    <i class="fa-solid fa-truck-fast"></i>
                </div>
            </div>
            <div class="text-3xl font-extrabold text-[#0F172A] font-heading" data-countup>{{ $stats['in_route'] }}</div>
            <div class="text-[11px] text-slate-400 font-medium">Paquetes para entregar</div>
        </div>

        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm border-l-4 border-l-[#10B981] space-y-2 interactive-card">
            <div class="flex items-center justify-between text-slate-500 text-xs font-semibold">
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Entregados con Recaudo</span>
                <div class="w-9 h-9 rounded-xl bg-emerald-50 text-[#10B981] border border-emerald-200/80 flex items-center justify-center text-sm font-bold">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
            </div>
            <div class="text-3xl font-extrabold text-[#10B981] font-heading" data-countup>{{ $stats['delivered_today'] }}</div>
            <div class="text-[11px] text-emerald-700 font-semibold flex items-center gap-1">
                <i class="fa-solid fa-hand-holding-dollar text-[10px]"></i>
                <span>Cobro efectivo / QR en mano</span>
            </div>
        </div>

        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm border-l-4 border-l-amber-500 space-y-2 interactive-card">
            <div class="flex items-center justify-between text-slate-500 text-xs font-semibold">
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Novedades Activas</span>
                <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 border border-amber-200/80 flex items-center justify-center text-sm font-bold">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </div>
            </div>
            <div class="text-3xl font-extrabold text-amber-600 font-heading" data-countup>{{ $stats['novedades_active'] }}</div>
            <div class="text-[11px] text-amber-700 font-semibold">Requieren gestión WhatsApp</div>
        </div>

        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm border-l-4 border-l-[#4F46E5] space-y-2 interactive-card">
            <div class="flex items-center justify-between text-slate-500 text-xs font-semibold">
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Por Recaudar COD</span>
                <div class="w-9 h-9 rounded-xl bg-indigo-50 text-[#4F46E5] border border-indigo-200/80 flex items-center justify-center text-sm font-bold">
                    <i class="fa-solid fa-hand-holding-dollar"></i>
                </div>
            </div>
            <div class="text-3xl font-extrabold text-[#4F46E5] font-heading font-mono" data-countup>
                Bs. {{ number_format($stats['cod_to_collect_bob'], 2) }}
            </div>
            <div class="text-[11px] text-slate-400 font-mono">Total asignado en calle</div>
        </div>
    </div>

    <!-- Tabla de Envíos en Ruta / Novedades -->
    <div class="bg-white rounded-2xl overflow-hidden shadow-sm border border-slate-200/80">
        <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white">
            <div>
                <h2 class="text-lg font-bold text-[#212832]">Hoja de Ruta y Gestión de Entregas</h2>
                <p class="text-xs text-slate-500">Haz clic en "Entregado" para recaudar o en "Reportar Novedad" si el cliente no responde.</p>
            </div>
            <span class="text-xs font-bold px-3 py-1 bg-slate-100 text-slate-700 rounded-lg">
                {{ $ordersInRoute->count() }} pedidos en gestión
            </span>
        </div>

        <div class="overflow-x-auto">
            <table id="tabla-pedidos-ruta" class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-4">Guía / Pedido</th>
                        <th class="py-3 px-4">Destinatario</th>
                        <th class="py-3 px-4">Dirección & Depto</th>
                        <th class="py-3 px-4">Total COD</th>
                        <th class="py-3 px-4">Estado</th>
                        <th class="py-3 px-4">Intentos</th>
                        <th class="py-3 px-4 text-center">Acciones en Campo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium bg-white">
                    @forelse($ordersInRoute as $order)
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-[#212832]">{{ $order->order_number }}</div>
                                <div class="text-[10px] text-slate-400 font-mono">{{ $order->tracking_number ?? 'DEX-PENDIENTE' }}</div>
                            </td>

                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-800">{{ $order->customer_name }}</div>
                                <div class="text-[11px] text-slate-500 flex items-center gap-1.5 mt-0.5">
                                    <i class="fa-brands fa-whatsapp text-emerald-600"></i>
                                    <span>{{ $order->customer_phone }}</span>
                                    <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $order->customer_phone) }}?text=Hola%20{{ urlencode($order->customer_name) }},%20te%20escribimos%20de%20DEX%20Bolivia%20Express.%20Tenemos%20tu%20pedido%20{{ $order->order_number }}%20en%20camino.%20¿Estás%20disponible%20para%20recibirlo?"
                                        target="_blank" class="text-emerald-700 hover:underline font-bold text-[10px] ml-1">
                                        Escribir
                                    </a>
                                </div>
                            </td>

                            <td class="py-3.5 px-4 max-w-xs">
                                <div class="font-semibold text-slate-800 truncate">{{ $order->shipping_address }}</div>
                                <div class="text-[10px] text-slate-500">{{ $order->shipping_city }}, <strong class="text-[#212832]">{{ $order->shipping_department }}</strong></div>
                                @if($order->shipping_reference)
                                    <div class="text-[10px] text-amber-700 italic truncate">Ref: {{ $order->shipping_reference }}</div>
                                @endif
                            </td>

                            <td class="py-3.5 px-4 font-mono font-bold text-[#0061f2] text-sm">
                                Bs. {{ number_format($order->total_amount_bob, 2) }}
                            </td>

                            <td class="py-3.5 px-4">
                                @if($order->status === 'failed_delivery')
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-300">
                                        <i class="fa-solid fa-triangle-exclamation"></i>
                                        <span>Novedad: {{ str_replace('_', ' ', $order->novedad_reason ?? 'Pendiente') }}</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-blue-50 text-blue-800 border border-blue-200">
                                        <i class="fa-solid fa-truck-fast"></i>
                                        <span>En Reparto</span>
                                    </span>
                                @endif
                            </td>

                            <td class="py-3.5 px-4">
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ ($order->delivery_attempts ?? 0) > 1 ? 'bg-red-100 text-red-800' : 'bg-slate-100 text-slate-700' }}">
                                    {{ $order->delivery_attempts ?? 0 }} / 3
                                </span>
                            </td>

                            <td class="py-3.5 px-4 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    <button @click="markAsDelivered('{{ $order->id }}', '{{ $order->order_number }}')"
                                        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm flex items-center gap-1.5 transition">
                                        <i class="fa-solid fa-check"></i>
                                        <span>Entregado</span>
                                    </button>

                                    <button @click="openNovedadModal('{{ $order->id }}', '{{ $order->order_number }}', '{{ $order->customer_name }}', '{{ $order->customer_phone }}')"
                                        class="px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-white font-bold text-xs shadow-sm flex items-center gap-1.5 transition">
                                        <i class="fa-solid fa-headset"></i>
                                        <span>Novedad</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-400">
                                <i class="fa-solid fa-truck-ramp-box text-3xl mb-2 text-slate-300"></i>
                                <div>No hay pedidos pendientes en la ruta actual.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Historial de Rendiciones de Caja COD (Liquidaciones Enviadas a Bolidrop) -->
    <div class="bg-white rounded-2xl overflow-hidden shadow-sm border border-slate-200/80">
        <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-indigo-50 text-[#4F46E5] flex items-center justify-center font-bold text-sm">
                    <i class="fa-solid fa-receipt"></i>
                </span>
                <div>
                    <h3 class="text-base font-bold text-[#212832]">Historial de Rendiciones de Caja COD a Bolidrop</h3>
                    <p class="text-xs text-slate-500">Liquidación de recaudos en efectivo/QR depositados a las cuentas centrales de la plataforma.</p>
                </div>
            </div>
            <button @click="openRendicionModal()"
                class="px-3.5 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold flex items-center gap-2 shadow-xs transition cursor-pointer">
                <i class="fa-solid fa-plus-circle text-amber-300"></i>
                <span>Nueva Rendición ({{ $deliveredOrdersToSettle->count() }} pendientes)</span>
            </button>
        </div>

        <div class="overflow-x-auto">
            <table id="tabla-historial-rendiciones" class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-4">Nro Rendición</th>
                        <th class="py-3 px-4">Fecha Depósito</th>
                        <th class="py-3 px-4">Órdenes</th>
                        <th class="py-3 px-4 text-right">Recaudo Total</th>
                        <th class="py-3 px-4 text-right">Fletes Retenidos</th>
                        <th class="py-3 px-4 text-right">Depósito Neto</th>
                        <th class="py-3 px-4">Comprobante</th>
                        <th class="py-3 px-4 text-center">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium bg-white">
                    @forelse($carrierSettlements as $st)
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="py-3 px-4 font-mono font-bold text-[#0F172A]">{{ $st->settlement_number }}</td>
                            <td class="py-3 px-4 text-slate-500">{{ $st->created_at->format('d/m/Y H:i') }}</td>
                            <td class="py-3 px-4 font-bold text-slate-700">{{ $st->orders_count ?? $st->orders()->count() }} pedidos</td>
                            <td class="py-3 px-4 text-right font-mono font-bold text-slate-900">Bs. {{ number_format($st->total_collected_bob, 2) }}</td>
                            <td class="py-3 px-4 text-right font-mono text-emerald-600 font-bold">-Bs. {{ number_format($st->courier_fees_earned_bob, 2) }}</td>
                            <td class="py-3 px-4 text-right font-mono font-black text-indigo-700">Bs. {{ number_format($st->net_deposit_amount_bob, 2) }}</td>
                            <td class="py-3 px-4">
                                @if($st->deposit_receipt_path)
                                    <a href="{{ asset('storage/' . $st->deposit_receipt_path) }}" target="_blank"
                                       class="inline-flex items-center gap-1 text-[11px] font-bold text-indigo-600 hover:text-indigo-800 underline">
                                        <i class="fa-solid fa-file-invoice"></i>
                                        <span>Ver Voucher</span>
                                    </a>
                                @else
                                    <span class="text-[11px] text-slate-400 font-mono">{{ $st->bank_reference ?? 'Sin referencia' }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center">
                                @if($st->status === 'approved')
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                        <i class="fa-solid fa-circle-check"></i> Aprobada & Conciliada
                                    </span>
                                @elseif($st->status === 'rejected')
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                        <i class="fa-solid fa-circle-xmark"></i> Rechazada
                                    </span>
                                @else
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200 animate-pulse">
                                        <i class="fa-solid fa-clock"></i> Pendiente Aprobación Bolidrop
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-8 text-center text-slate-400">
                                <i class="fa-solid fa-money-bill-transfer text-2xl mb-1 text-slate-300"></i>
                                <div>No hay rendiciones de caja registradas aún.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal de Registro de Novedades (DEX Call Center) -->
    <div x-show="modalNovedad.show" x-cloak class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-lg rounded-2xl p-6 shadow-2xl border border-slate-200" @click.away="modalNovedad.show = false">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-full bg-amber-100 text-amber-800 flex items-center justify-center font-bold text-sm">
                        <i class="fa-solid fa-phone-volume"></i>
                    </span>
                    <div>
                        <h3 class="font-bold text-[#212832] text-base">Registrar Novedad de Entrega</h3>
                        <p class="text-xs text-slate-500" x-text="'Pedido: ' + modalNovedad.orderNumber"></p>
                    </div>
                </div>
                <button @click="modalNovedad.show = false" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>

            <form @submit.prevent="submitNovedad()" class="space-y-4 pt-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Motivo de la Novedad:</label>
                    <select x-model="modalNovedad.reason" required
                        class="w-full p-2.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-800 text-xs focus:bg-white focus:outline-none focus:border-emerald-500">
                        <option value="cliente_ausente">Cliente ausente en domicilio</option>
                        <option value="telefono_apagado">Teléfono apagado / Sin señal</option>
                        <option value="direccion_incompleta">Dirección o referencia incompleta</option>
                        <option value="rechazo_sin_dinero">Cliente solicita reprogramar (Sin efectivo hoy)</option>
                        <option value="rechazo_definitivo">Cliente canceló / No reconoce el pedido</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Reprogramar Fecha de Entrega (opcional):</label>
                    <input type="date" x-model="modalNovedad.rescheduledDate"
                        class="w-full p-2.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-800 text-xs focus:bg-white focus:outline-none focus:border-emerald-500">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Observaciones / Notas del Courier:</label>
                    <textarea x-model="modalNovedad.notes" rows="3" placeholder="Ej: Se tocó el timbre, atendió familiar indicando que vuelve a las 18:00..."
                        class="w-full p-2.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-800 text-xs focus:bg-white focus:outline-none focus:border-emerald-500"></textarea>
                </div>

                <!-- Botón WhatsApp Rápido -->
                <div class="p-3 bg-emerald-50 rounded-xl border border-emerald-200 text-xs text-emerald-800 flex items-center justify-between">
                    <div>
                        <div class="font-bold">Contactar al Cliente de Inmediato</div>
                        <div class="text-[11px] text-emerald-700" x-text="modalNovedad.customerName + ' (' + modalNovedad.customerPhone + ')'"></div>
                    </div>
                    <a :href="'https://wa.me/' + modalNovedad.customerPhone.replace(/[^0-9]/g, '') + '?text=Hola%20' + encodeURIComponent(modalNovedad.customerName) + ',%20el%20repartidor%20de%20DEX%20Bolivia%20estuvo%20en%20tu%20dirección.%20¿Cuándo%20podemos%20reprogramar%20tu%20entrega?'"
                        target="_blank" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-bold text-xs flex items-center gap-1.5 shadow-sm hover:bg-emerald-700">
                        <i class="fa-brands fa-whatsapp"></i>
                        <span>WhatsApp</span>
                    </a>
                </div>

                <div class="flex items-center justify-end gap-3 pt-2">
                    <button type="button" @click="modalNovedad.show = false"
                        class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-bold text-xs hover:bg-slate-50">
                        Cancelar
                    </button>
                    <button type="submit" :disabled="modalNovedad.submitting"
                        class="btn-scarlet px-5 py-2 rounded-xl font-bold text-xs shadow-md">
                        <span x-show="!modalNovedad.submitting">Guardar Novedad</span>
                        <span x-show="modalNovedad.submitting">Guardando...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal de Rendición de Caja de Recaudos COD a Bolidrop -->
    <div x-show="modalRendicion.show" x-cloak class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl rounded-2xl p-6 shadow-2xl border border-slate-200" @click.away="modalRendicion.show = false">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-full bg-indigo-100 text-indigo-800 flex items-center justify-center font-bold text-sm">
                        <i class="fa-solid fa-receipt"></i>
                    </span>
                    <div>
                        <h3 class="font-bold text-[#212832] text-base">Rendir Caja de Recaudos COD a Bolidrop</h3>
                        <p class="text-xs text-slate-500">Liquidación de efectivo/QR cobrado en destino tras entregas exitosas</p>
                    </div>
                </div>
                <button @click="modalRendicion.show = false" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>

            @if($deliveredOrdersToSettle->isEmpty())
                <div class="py-8 text-center space-y-2">
                    <div class="w-12 h-12 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto text-xl">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                    <div class="font-bold text-slate-800 text-sm">¡Al día! No tienes pedidos pendientes de rendir</div>
                    <p class="text-xs text-slate-500 max-w-sm mx-auto">Todos los pedidos entregados ya han sido declarados o conciliados con la administración central de Bolidrop.</p>
                    <button type="button" @click="modalRendicion.show = false" class="mt-2 px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl">Cerrar</button>
                </div>
            @else
                <form action="{{ route('carrier.settlements.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4 pt-4">
                    @csrf
                    @foreach($deliveredOrdersToSettle as $order)
                        <input type="hidden" name="order_ids[]" value="{{ $order->id }}">
                    @endforeach
                    <input type="hidden" name="total_collected" value="{{ $deliveredOrdersToSettle->sum('total_amount_bob') }}">
                    <input type="hidden" name="fees_earned" value="{{ $deliveredOrdersToSettle->sum('shipping_fee_bob') }}">
                    <input type="hidden" name="net_deposit" value="{{ max(0, $deliveredOrdersToSettle->sum('total_amount_bob') - $deliveredOrdersToSettle->sum('shipping_fee_bob')) }}">
                    <input type="hidden" name="payment_method" value="bank_transfer">

                    <!-- Resumen Financiero Automático -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3.5 bg-slate-50 rounded-xl border border-slate-200/80">
                        <div class="space-y-0.5">
                            <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Recaudo Bruto Cobrado:</span>
                            <div class="text-base font-extrabold text-slate-900 font-mono">
                                Bs. {{ number_format($deliveredOrdersToSettle->sum('total_amount_bob'), 2) }}
                            </div>
                            <div class="text-[10px] text-slate-500">{{ $deliveredOrdersToSettle->count() }} órdenes entregadas</div>
                        </div>
                        <div class="space-y-0.5">
                            <span class="text-[10px] font-bold text-emerald-700 uppercase tracking-wider">Tus Fletes Retenidos:</span>
                            <div class="text-base font-extrabold text-emerald-600 font-mono">
                                -Bs. {{ number_format($deliveredOrdersToSettle->sum('shipping_fee_bob'), 2) }}
                            </div>
                            <div class="text-[10px] text-emerald-600 font-semibold">Descontado directo para ti</div>
                        </div>
                        <div class="space-y-0.5 border-l-2 sm:border-l sm:pl-3 border-indigo-200">
                            <span class="text-[10px] font-bold text-indigo-700 uppercase tracking-wider">Neto a Depositar:</span>
                            <div class="text-lg font-black text-indigo-700 font-mono">
                                Bs. {{ number_format(max(0, $deliveredOrdersToSettle->sum('total_amount_bob') - $deliveredOrdersToSettle->sum('shipping_fee_bob')), 2) }}
                            </div>
                            <div class="text-[10px] text-indigo-600 font-bold">Transferencia a Bolidrop</div>
                        </div>
                    </div>

                    <!-- Datos Bancarios Oficiales de Bolidrop -->
                    <div class="p-3 bg-indigo-50/70 border border-indigo-200/80 rounded-xl text-xs space-y-1">
                        <div class="font-bold text-indigo-950 flex items-center gap-1.5">
                            <i class="fa-solid fa-building-columns text-indigo-600"></i>
                            <span>Depositar a la cuenta oficial de Bolidrop Bolivia:</span>
                        </div>
                        <div class="text-indigo-900 text-[11px] grid grid-cols-1 sm:grid-cols-2 gap-2 mt-1">
                            <div><strong>Banco:</strong> {{ $financialSettings->bank_name ?? 'Banco Unión S.A.' }}</div>
                            <div><strong>Nro Cuenta:</strong> <span class="font-mono font-bold">{{ $financialSettings->bank_account_number ?? '100000-4829104-BOB' }}</span></div>
                            <div class="sm:col-span-2"><strong>Titular:</strong> {{ $financialSettings->bank_account_name ?? 'Bolidrop FinTech Logística Bolivia S.R.L.' }}</div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Monto Depositado (Bs.):</label>
                            <input type="number" step="0.01" name="deposit_amount_bob" required
                                value="{{ max(0, $deliveredOrdersToSettle->sum('total_amount_bob') - $deliveredOrdersToSettle->sum('shipping_fee_bob')) }}"
                                class="w-full p-2.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-800 text-xs font-mono font-bold focus:bg-white focus:outline-none focus:border-indigo-500">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Nro de Referencia / Transacción:</label>
                            <input type="text" name="bank_reference" required placeholder="Ej: TRANSF-BCP-984310"
                                class="w-full p-2.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-800 text-xs font-mono focus:bg-white focus:outline-none focus:border-indigo-500">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Adjuntar Comprobante de Depósito / QR (Imagen o PDF):</label>
                        <input type="file" name="deposit_receipt" accept="image/*,application/pdf" required
                            class="w-full p-2 rounded-xl border border-slate-200 bg-white text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Notas / Observaciones de la Ruta:</label>
                        <textarea name="notes" rows="2" placeholder="Ej: Ruta zona Norte y Centro liquidada completa en Banco Unión."
                            class="w-full p-2 rounded-xl border border-slate-200 bg-slate-50 text-xs focus:bg-white focus:outline-none focus:border-indigo-500"></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-2">
                        <button type="button" @click="modalRendicion.show = false"
                            class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-bold text-xs hover:bg-slate-50 cursor-pointer">
                            Cancelar
                        </button>
                        <button type="submit"
                            class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-700 hover:from-indigo-500 hover:to-indigo-600 text-white font-bold text-xs shadow-md flex items-center gap-2 cursor-pointer transition">
                            <i class="fa-solid fa-paper-plane text-xs"></i>
                            <span>Enviar Rendición de Recaudo a Bolidrop</span>
                        </button>
                    </div>
                </form>
            @endif
        </div>
    </div>

</div>

<script>
function carrierPanelApp() {
    return {
        toast: { show: false, message: '', type: 'success' },
        modalRendicion: { show: false },
        openRendicionModal() {
            this.modalRendicion.show = true;
        },
        modalNovedad: {
            show: false,
            orderId: '',
            orderNumber: '',
            customerName: '',
            customerPhone: '',
            reason: 'cliente_ausente',
            rescheduledDate: '',
            notes: '',
            submitting: false
        },

        openNovedadModal(id, number, name, phone) {
            this.modalNovedad.orderId = id;
            this.modalNovedad.orderNumber = number;
            this.modalNovedad.customerName = name;
            this.modalNovedad.customerPhone = phone;
            this.modalNovedad.reason = 'cliente_ausente';
            this.modalNovedad.notes = '';
            this.modalNovedad.rescheduledDate = '';
            this.modalNovedad.show = true;
        },

        async markAsDelivered(orderId, orderNumber) {
            const ok = await window.$confirm(`¿Confirmas que el pedido ${orderNumber} fue entregado con éxito al cliente y se recaudó el monto COD en efectivo/QR?`, {
                title: 'Confirmar Entrega y Cobro COD',
                type: 'success',
                confirmText: 'Sí, Entregado'
            });
            if (!ok) return;

            try {
                const response = await fetch(`/orders/${orderId}/status`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ status: 'delivered' })
                });

                const data = await response.json();
                if (response.ok && data.status === 'success') {
                    this.showToast(`¡Pedido ${orderNumber} entregado y liquidado con éxito!`, 'success');
                    setTimeout(() => window.location.reload(), 1200);
                } else {
                    this.showToast(data.message || 'Error al actualizar pedido.', 'error');
                }
            } catch (err) {
                this.showToast('Error de comunicación con el servidor.', 'error');
            }
        },

        async submitNovedad() {
            this.modalNovedad.submitting = true;
            try {
                const response = await fetch(`/orders/${this.modalNovedad.orderId}/status`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        status: 'failed_delivery',
                        novedad_reason: this.modalNovedad.reason,
                        novedad_notes: this.modalNovedad.notes,
                        rescheduled_delivery_at: this.modalNovedad.rescheduledDate ? this.modalNovedad.rescheduledDate + ' 10:00:00' : null
                    })
                });

                const data = await response.json();
                if (response.ok && data.status === 'success') {
                    this.showToast(`Novedad registrada para el pedido ${this.modalNovedad.orderNumber}.`, 'success');
                    this.modalNovedad.show = false;
                    setTimeout(() => window.location.reload(), 1200);
                } else {
                    this.showToast(data.message || 'Error al registrar novedad.', 'error');
                }
            } catch (err) {
                this.showToast('Error de comunicación con el servidor.', 'error');
            } finally {
                this.modalNovedad.submitting = false;
            }
        },

        showToast(message, type = 'success') {
            this.toast.message = message;
            this.toast.type = type;
            this.toast.show = true;
            setTimeout(() => { this.toast.show = false; }, 4000);
        }
    }
}
</script>
@endsection



