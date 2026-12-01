{{-- ========================================================================== --}}
{{-- PRODUCT WAREHOUSE MANAGER MODAL — Asignación y Reasignación Multi-Almacén  --}}
{{-- Triggered via: $dispatch('open-product-warehouses-modal', { productId })   --}}
{{-- Evita duplicación de productos e imágenes al distribuir 1 SKU en N bodegas --}}
{{-- ========================================================================== --}}
<div x-data="{
    open: false,
    loading: false,
    saving: false,
    activeTab: 'assign',
    productId: null,
    product: null,
    assigned: [],
    eligible: [],
    whSearch: '',
    whDeptFilter: 'all',
    feedbackMsg: '',
    feedbackType: 'success',
    didMutate: false,

    // Filas editables para asignación masiva (mapa warehouse_id => { selected, stock_physical, visible_public, visible_sellers, is_assigned, stock_reserved, stock_available, original_stock })
    rows: [],

    // Formulario de reasignación / movimiento
    reassignForm: {
        from_warehouse_id: '',
        to_warehouse_id: '',
        quantity: 0,
        detach_origin_if_empty: true,
        notes: ''
    },

    csrf() {
        return document.querySelector('meta[name=csrf-token]')?.content || '{{ csrf_token() }}';
    },

    async openModal(productId) {
        if (!productId) return;
        this.productId = String(productId);
        this.open = true;
        this.activeTab = 'assign';
        this.whSearch = '';
        this.whDeptFilter = 'all';
        this.feedbackMsg = '';
        this.didMutate = false;
        document.body.style.overflow = 'hidden';
        await this.fetchData();
    },

    closeModal() {
        this.open = false;
        document.body.style.overflow = '';
        if (this.didMutate) {
            window.location.reload();
        }
    },

    async fetchData() {
        this.loading = true;
        try {
            const res = await fetch(`/products/${this.productId}/warehouses`, {
                headers: { 'Accept': 'application/json' }
            });
            const json = await res.json();
            if (!res.ok || json.status !== 'success') {
                this.showFeedback(json.message || 'No se pudo cargar la información de almacenes.', 'error');
                return;
            }
            this.product = json.data.product;
            this.assigned = json.data.assigned_warehouses || [];
            this.eligible = json.data.eligible_warehouses || [];
            this.buildRows();
            this.initReassignForm();
        } catch (e) {
            this.showFeedback('Error de conexión al consultar los almacenes del producto.', 'error');
        } finally {
            this.loading = false;
        }
    },

    buildRows() {
        const assignedMap = {};
        for (const a of this.assigned) {
            assignedMap[String(a.warehouse_id)] = a;
        }

        this.rows = this.eligible.map(wh => {
            const existing = assignedMap[String(wh.id)];
            return {
                warehouse_id: String(wh.id),
                name: wh.name,
                code: wh.code,
                department: wh.department || '',
                city: wh.city || '',
                is_central: !!wh.is_central,
                is_assigned: !!existing,
                selected: !!existing,
                stock_physical: existing ? Number(existing.stock_physical) : 0,
                original_stock: existing ? Number(existing.stock_physical) : 0,
                stock_reserved: existing ? Number(existing.stock_reserved) : 0,
                stock_available: existing ? Number(existing.stock_available) : 0,
                visible_public: existing ? !!existing.visible_public : true,
                visible_sellers: existing ? !!existing.visible_sellers : true,
            };
        });
    },

    initReassignForm() {
        const firstAssigned = this.assigned[0] || null;
        this.reassignForm.from_warehouse_id = firstAssigned ? String(firstAssigned.warehouse_id) : '';
        this.reassignForm.quantity = firstAssigned ? Number(firstAssigned.stock_available) : 0;
        const firstOther = this.eligible.find(w => String(w.id) !== this.reassignForm.from_warehouse_id);
        this.reassignForm.to_warehouse_id = firstOther ? String(firstOther.id) : '';
        this.reassignForm.detach_origin_if_empty = true;
        this.reassignForm.notes = '';
    },

    onFromWarehouseChange() {
        const found = this.assigned.find(a => String(a.warehouse_id) === String(this.reassignForm.from_warehouse_id));
        this.reassignForm.quantity = found ? Number(found.stock_available) : 0;
        if (this.reassignForm.to_warehouse_id === this.reassignForm.from_warehouse_id) {
            const other = this.eligible.find(w => String(w.id) !== String(this.reassignForm.from_warehouse_id));
            this.reassignForm.to_warehouse_id = other ? String(other.id) : '';
        }
    },

    get selectedOrigin() {
        return this.assigned.find(a => String(a.warehouse_id) === String(this.reassignForm.from_warehouse_id)) || null;
    },

    get availableDepartments() {
        const set = new Set(this.rows.map(r => r.department).filter(Boolean));
        return Array.from(set).sort();
    },

    get filteredRows() {
        const q = this.whSearch.toLowerCase().trim();
        return this.rows.filter(r => {
            const matchDept = this.whDeptFilter === 'all' || r.department === this.whDeptFilter;
            const matchText = !q
                || r.name.toLowerCase().includes(q)
                || r.code.toLowerCase().includes(q)
                || r.city.toLowerCase().includes(q)
                || r.department.toLowerCase().includes(q);
            return matchDept && matchText;
        });
    },

    get selectedCount() {
        return this.rows.filter(r => r.selected).length;
    },

    get totalStockAssigned() {
        return this.rows.filter(r => r.selected).reduce((acc, r) => acc + Math.max(0, Number(r.stock_physical) || 0), 0);
    },

    showFeedback(msg, type = 'success') {
        this.feedbackMsg = msg;
        this.feedbackType = type;
    },

    async saveAssignments() {
        const chosen = this.rows.filter(r => r.selected);
        if (chosen.length === 0) {
            this.showFeedback('Selecciona al menos un almacén para guardar la asignación.', 'error');
            return;
        }

        this.saving = true;
        this.feedbackMsg = '';
        try {
            const payload = {
                assignments: chosen.map(r => ({
                    warehouse_id: r.warehouse_id,
                    stock_physical: Math.max(0, parseInt(r.stock_physical, 10) || 0),
                    visible_public: !!r.visible_public,
                    visible_sellers: !!r.visible_sellers,
                }))
            };

            const res = await fetch(`/products/${this.productId}/warehouses/sync`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrf()
                },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            if (!res.ok || json.status !== 'success') {
                this.showFeedback(json.message || 'No se pudo guardar la asignación.', 'error');
                return;
            }
            this.didMutate = true;
            this.showFeedback(json.message || 'Almacenes actualizados correctamente.', 'success');
            await this.fetchData();
        } catch (e) {
            this.showFeedback('Error de conexión al guardar asignaciones.', 'error');
        } finally {
            this.saving = false;
        }
    },

    async detachWarehouse(row) {
        if (row.stock_physical > 0 || row.stock_reserved > 0) {
            this.showFeedback('Para retirar de este almacén, primero reasigna el stock a otro almacén o ajústalo a 0.', 'error');
            return;
        }
        this.saving = true;
        this.feedbackMsg = '';
        try {
            const res = await fetch(`/products/${this.productId}/warehouses/${row.warehouse_id}`, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrf()
                }
            });
            const json = await res.json();
            if (!res.ok || json.status !== 'success') {
                this.showFeedback(json.message || 'No se pudo desvincular el almacén.', 'error');
                return;
            }
            this.didMutate = true;
            this.showFeedback(json.message || 'Almacén desvinculado.', 'success');
            await this.fetchData();
        } catch (e) {
            this.showFeedback('Error de conexión al desvincular almacén.', 'error');
        } finally {
            this.saving = false;
        }
    },

    async submitReassign() {
        if (!this.reassignForm.from_warehouse_id || !this.reassignForm.to_warehouse_id) {
            this.showFeedback('Selecciona el almacén de origen y el almacén de destino.', 'error');
            return;
        }
        this.saving = true;
        this.feedbackMsg = '';
        try {
            const res = await fetch(`/products/${this.productId}/warehouses/reassign`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrf()
                },
                body: JSON.stringify({
                    from_warehouse_id: this.reassignForm.from_warehouse_id,
                    to_warehouse_id: this.reassignForm.to_warehouse_id,
                    quantity: Math.max(0, parseInt(this.reassignForm.quantity, 10) || 0),
                    detach_origin_if_empty: !!this.reassignForm.detach_origin_if_empty,
                    notes: this.reassignForm.notes || null
                })
            });
            const json = await res.json();
            if (!res.ok || json.status !== 'success') {
                this.showFeedback(json.message || 'Error al reasignar el almacén.', 'error');
                return;
            }
            this.didMutate = true;
            this.showFeedback(json.message || 'Reasignación completada.', 'success');
            await this.fetchData();
        } catch (e) {
            this.showFeedback('Error de conexión al reasignar.', 'error');
        } finally {
            this.saving = false;
        }
    }
}"
@open-product-warehouses-modal.window="openModal($event.detail.productId || $event.detail.id)"
@keydown.escape.window="if (open) closeModal()"
x-cloak>

    <!-- Backdrop -->
    <div x-show="open" x-transition.opacity class="fixed inset-0 z-[85] bg-slate-900/65 backdrop-blur-xs" @click="closeModal()"></div>

    <!-- Modal -->
    <div x-show="open" x-transition class="fixed inset-0 z-[86] flex items-center justify-center p-3 sm:p-5 overflow-y-auto">
        <div @click.stop class="relative w-full max-w-4xl bg-white rounded-3xl border border-slate-200 shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">

            <!-- Header -->
            <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between gap-4 shrink-0">
                <div class="flex items-center gap-3 min-w-0">
                    <template x-if="product?.image">
                        <img :src="product.image" :alt="product.name" class="w-11 h-11 rounded-xl object-cover bg-white p-0.5 shrink-0">
                    </template>
                    <template x-if="!product?.image">
                        <div class="w-11 h-11 rounded-xl bg-indigo-500/20 border border-indigo-400/30 text-indigo-200 flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-warehouse"></i>
                        </div>
                    </template>
                    <div class="min-w-0">
                        <h3 class="font-bold text-sm sm:text-base font-heading truncate" x-text="product ? product.name : 'Gestión Multi-Almacén'"></h3>
                        <div class="flex items-center gap-2 text-[11px] text-slate-300 flex-wrap">
                            <span class="font-mono text-amber-300 font-bold" x-show="product?.sku" x-text="'SKU: ' + (product?.sku || '')"></span>
                            <span class="px-2 py-0.2 rounded-full bg-emerald-500/20 text-emerald-300 border border-emerald-400/30 text-[10px] font-bold">
                                1 Producto Único • Sin Duplicar Imágenes
                            </span>
                        </div>
                    </div>
                </div>
                <button type="button" @click="closeModal()" class="w-8 h-8 rounded-xl bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer transition shrink-0">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <!-- Tabs -->
            <div class="px-6 py-2.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 shrink-0">
                <div class="inline-flex bg-slate-200/70 p-1 rounded-xl">
                    <button type="button" @click="activeTab = 'assign'"
                        :class="activeTab === 'assign' ? 'bg-white text-indigo-700 shadow-xs font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                        class="px-3.5 py-1.5 rounded-lg text-xs transition flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-layer-group text-emerald-600"></i>
                        <span>Asignar Multi-Almacén</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-indigo-100 text-indigo-800 font-mono" x-text="assigned.length"></span>
                    </button>
                    <button type="button" @click="activeTab = 'reassign'"
                        :class="activeTab === 'reassign' ? 'bg-white text-indigo-700 shadow-xs font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                        class="px-3.5 py-1.5 rounded-lg text-xs transition flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-right-left text-amber-600"></i>
                        <span>Reasignar / Mover Stock</span>
                    </button>
                </div>

                <div class="text-[11px] text-slate-600 font-semibold">
                    Stock total asignado: <strong class="font-mono text-emerald-700" x-text="totalStockAssigned + ' uds'"></strong>
                    en <strong class="font-mono text-indigo-700" x-text="selectedCount + ' almacén(es)'"></strong>
                </div>
            </div>

            <!-- Alerta de Feedback -->
            <div x-show="feedbackMsg" x-cloak class="px-6 pt-3 shrink-0">
                <div :class="feedbackType === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900'"
                     class="px-3.5 py-2.5 rounded-xl border text-xs font-bold flex items-center justify-between gap-2">
                    <span class="flex items-center gap-2">
                        <i :class="feedbackType === 'success' ? 'fa-solid fa-circle-check text-emerald-600' : 'fa-solid fa-triangle-exclamation text-rose-600'"></i>
                        <span x-text="feedbackMsg"></span>
                    </span>
                    <button type="button" @click="feedbackMsg = ''" class="opacity-60 hover:opacity-100 cursor-pointer">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>

            <!-- Body -->
            <div class="p-6 overflow-y-auto flex-grow">
                <div x-show="loading" class="py-12 text-center text-slate-500 text-xs">
                    <i class="fa-solid fa-spinner fa-spin text-2xl text-indigo-600 mb-2 block"></i>
                    Cargando almacenes disponibles para tu perfil...
                </div>

                <!-- TAB 1: ASIGNACIÓN MULTI-ALMACÉN -->
                <div x-show="!loading && activeTab === 'assign'" class="space-y-4">
                    <div class="flex flex-col sm:flex-row gap-2.5 items-stretch sm:items-center justify-between">
                        <div class="relative flex-grow">
                            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                            <input type="text" x-model="whSearch" placeholder="Filtrar almacenes por nombre, código o ciudad..."
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-8 pr-3 py-2 text-xs focus:bg-white focus:outline-none focus:border-indigo-500">
                        </div>
                        <select x-model="whDeptFilter" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:bg-white focus:outline-none focus:border-indigo-500">
                            <option value="all">Todos los Departamentos</option>
                            <template x-for="d in availableDepartments" :key="d">
                                <option :value="d" x-text="d"></option>
                            </template>
                        </select>
                    </div>

                    <div class="border border-slate-200 rounded-2xl overflow-hidden">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-[10px] uppercase font-bold text-slate-500 border-b border-slate-200">
                                <tr>
                                    <th class="py-2.5 px-3 text-center w-10">Usar</th>
                                    <th class="py-2.5 px-3">Almacén / Ubicación</th>
                                    <th class="py-2.5 px-3 w-32 text-center">Stock Físico</th>
                                    <th class="py-2.5 px-3 text-center">Reserv. / Disp.</th>
                                    <th class="py-2.5 px-3 text-center">Visibilidad</th>
                                    <th class="py-2.5 px-3 text-right">Acción</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="row in filteredRows" :key="row.warehouse_id">
                                    <tr :class="row.selected ? 'bg-indigo-50/35' : 'hover:bg-slate-50'" class="transition">
                                        <td class="py-2.5 px-3 text-center">
                                            <input type="checkbox" x-model="row.selected" :disabled="row.is_assigned && (row.stock_physical > 0 || row.stock_reserved > 0)"
                                                class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer disabled:opacity-50">
                                        </td>
                                        <td class="py-2.5 px-3">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="font-bold text-slate-900" x-text="row.name"></span>
                                                <span class="text-[10px] font-mono bg-slate-100 text-slate-600 px-1.5 py-0.2 rounded border border-slate-200" x-text="row.code"></span>
                                                <template x-if="row.is_central">
                                                    <span class="text-[9px] font-bold uppercase px-1.5 py-0.2 rounded-full bg-amber-100 text-amber-800 border border-amber-200">Central Admin</span>
                                                </template>
                                            </div>
                                            <div class="text-[10px] text-slate-500" x-text="row.city + ' (' + row.department + ')'"></div>
                                        </td>
                                        <td class="py-2.5 px-3 text-center">
                                            <input type="number" min="0" x-model.number="row.stock_physical"
                                                @input="if (row.stock_physical > 0) row.selected = true"
                                                :disabled="!row.selected"
                                                class="w-24 text-center font-mono font-bold px-2 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-900 disabled:bg-slate-100 disabled:text-slate-400 focus:outline-none focus:border-indigo-500">
                                        </td>
                                        <td class="py-2.5 px-3 text-center font-mono text-[11px]">
                                            <span class="text-amber-700" title="Reservado en pedidos" x-text="row.stock_reserved + ' res'"></span>
                                            <span class="text-slate-300 mx-1">/</span>
                                            <span class="text-emerald-700 font-bold" title="Disponible" x-text="Math.max(0, (parseInt(row.stock_physical, 10) || 0) - row.stock_reserved) + ' disp'"></span>
                                        </td>
                                        <td class="py-2.5 px-3 text-center">
                                            <div class="flex items-center justify-center gap-2 text-[10px]">
                                                <label class="inline-flex items-center gap-1 cursor-pointer">
                                                    <input type="checkbox" x-model="row.visible_public" :disabled="!row.selected" class="rounded border-slate-300 text-emerald-600">
                                                    <span>Catálogo</span>
                                                </label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer">
                                                    <input type="checkbox" x-model="row.visible_sellers" :disabled="!row.selected" class="rounded border-slate-300 text-indigo-600">
                                                    <span>Vendedores</span>
                                                </label>
                                            </div>
                                        </td>
                                        <td class="py-2.5 px-3 text-right">
                                            <template x-if="row.is_assigned && row.stock_physical === 0 && row.stock_reserved === 0">
                                                <button type="button" @click="detachWarehouse(row)" :disabled="saving"
                                                    class="px-2 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[10px] font-bold cursor-pointer">
                                                    <i class="fa-solid fa-unlink"></i> Retirar
                                                </button>
                                            </template>
                                            <template x-if="row.is_assigned && (row.stock_physical > 0 || row.stock_reserved > 0)">
                                                <span class="text-[10px] text-emerald-700 font-bold">Asignado</span>
                                            </template>
                                            <template x-if="!row.is_assigned">
                                                <span class="text-[10px] text-slate-400" x-text="row.selected ? 'Por asignar' : 'Disponible'"></span>
                                            </template>
                                        </td>
                                    </tr>
                                </template>
                                <tr x-show="filteredRows.length === 0">
                                    <td colspan="6" class="py-8 text-center text-slate-400">
                                        No hay almacenes activos que coincidan con el filtro.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- TAB 2: REASIGNAR / MOVER STOCK ENTRE ALMACENES -->
                <div x-show="!loading && activeTab === 'reassign'" class="space-y-4 text-xs">
                    <template x-if="assigned.length === 0">
                        <div class="p-8 text-center bg-slate-50 rounded-2xl border border-dashed border-slate-200 text-slate-500">
                            <i class="fa-solid fa-warehouse text-2xl text-slate-300 mb-2 block"></i>
                            Este producto todavía no está asignado a ningún almacén. Asígnalo primero en la pestaña <strong>Asignar Multi-Almacén</strong>.
                        </div>
                    </template>

                    <template x-if="assigned.length > 0">
                        <div class="space-y-4">
                            <div class="p-3.5 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-950 text-[11px] leading-relaxed">
                                <i class="fa-solid fa-circle-info text-indigo-600 mr-1"></i>
                                Reasignar traslada el stock disponible al almacén destino con registro automático en el <strong>Kardex</strong> y <strong>Transferencias</strong>, manteniendo un único producto y una sola imagen en el catálogo.
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block font-bold text-slate-700 mb-1">Almacén Origen *</label>
                                    <select x-model="reassignForm.from_warehouse_id" @change="onFromWarehouseChange()"
                                        class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-800 focus:bg-white focus:outline-none focus:border-indigo-500">
                                        <template x-for="a in assigned" :key="a.warehouse_id">
                                            <option :value="a.warehouse_id" x-text="a.warehouse_name + ' (' + a.department + ') — Disp: ' + a.stock_available + ' uds'"></option>
                                        </template>
                                    </select>
                                </div>

                                <div>
                                    <label class="block font-bold text-slate-700 mb-1">Almacén Destino *</label>
                                    <select x-model="reassignForm.to_warehouse_id"
                                        class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-800 focus:bg-white focus:outline-none focus:border-indigo-500">
                                        <option value="">Selecciona destino...</option>
                                        <template x-for="wh in eligible.filter(w => String(w.id) !== String(reassignForm.from_warehouse_id))" :key="wh.id">
                                            <option :value="wh.id" x-text="wh.name + ' (' + wh.code + ' • ' + wh.department + ')' + (wh.is_central ? ' [Central]' : '')"></option>
                                        </template>
                                    </select>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="font-bold text-slate-700">Cantidad a Reasignar (uds)</label>
                                        <button type="button" x-show="selectedOrigin"
                                            @click="reassignForm.quantity = Number(selectedOrigin.stock_available)"
                                            class="text-[10px] font-bold text-indigo-600 hover:underline cursor-pointer">
                                            Mover todo (<span x-text="selectedOrigin?.stock_available || 0"></span> uds)
                                        </button>
                                    </div>
                                    <input type="number" min="0" :max="selectedOrigin?.stock_available || 0" x-model.number="reassignForm.quantity"
                                        class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm font-mono font-bold text-slate-900 focus:bg-white focus:outline-none focus:border-indigo-500">
                                </div>

                                <div>
                                    <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
                                        <input type="checkbox" x-model="reassignForm.detach_origin_if_empty" class="rounded border-slate-300 text-indigo-600">
                                        <span class="text-[11px] font-semibold text-slate-700">Retirar del almacén origen si queda en 0</span>
                                    </label>
                                </div>
                            </div>

                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Notas / Motivo para Kardex (Opcional)</label>
                                <input type="text" x-model="reassignForm.notes" placeholder="Ej: Redistribución de inventario a sucursal Oruro"
                                    class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-800 focus:bg-white focus:outline-none focus:border-indigo-500">
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Footer -->
            <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-between gap-2 shrink-0">
                <button type="button" @click="closeModal()" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-200/70 cursor-pointer transition">
                    Cerrar
                </button>

                <div class="flex items-center gap-2">
                    <button type="button" x-show="activeTab === 'assign'" @click="saveAssignments()" :disabled="saving || loading"
                        class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-700 hover:from-indigo-500 hover:to-indigo-600 text-white text-xs font-bold shadow-sm flex items-center gap-2 cursor-pointer disabled:opacity-50 transition">
                        <i class="fa-solid fa-floppy-disk" x-show="!saving"></i>
                        <i class="fa-solid fa-spinner fa-spin" x-show="saving"></i>
                        <span x-text="saving ? 'Guardando...' : 'Guardar Asignación Multi-Almacén'"></span>
                    </button>

                    <button type="button" x-show="activeTab === 'reassign' && assigned.length > 0" @click="submitReassign()" :disabled="saving || loading || !reassignForm.to_warehouse_id"
                        class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white text-xs font-bold shadow-sm flex items-center gap-2 cursor-pointer disabled:opacity-50 transition">
                        <i class="fa-solid fa-right-left" x-show="!saving"></i>
                        <i class="fa-solid fa-spinner fa-spin" x-show="saving"></i>
                        <span x-text="saving ? 'Reasignando...' : 'Ejecutar Reasignación'"></span>
                    </button>
                </div>
            </div>

        </div>
    </div>
</div>
