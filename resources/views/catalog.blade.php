@extends('layouts.app')

@section('title', 'Megabodega Mayorista | Catálogo de Productos Bolivia')

@section('content')
@php
    $canSeeWholesaleCost = auth()->check() && in_array(auth()->user()->role, ['dropshipper', 'provider', 'tenant_admin', 'admin', 'superadmin'], true);

    $warehousesListJson = ($warehouses ?? collect())->map(fn ($wh) => [
        'id'         => (string) $wh->id,
        'name'       => $wh->name,
        'code'       => $wh->code,
        'department' => $wh->department ?? '',
        'dept_lower' => mb_strtolower($wh->department ?? ''),
        'city'       => $wh->city ?? '',
        'is_central' => empty($wh->provider_id),
    ])->values();

    $departmentsListJson = ($departments ?? collect())->map(fn ($dept) => [
        'label' => $dept,
        'key'   => mb_strtolower($dept),
    ])->values();

    $catalogProductsJson = $products->map(function ($p) use ($canSeeWholesaleCost) {
        $stockByWh = [];
        $whIds = [];
        $deptKeys = [];

        foreach ($p->warehouseInventories as $inv) {
            if (!$inv->warehouse || !$inv->warehouse->is_active) {
                continue;
            }
            $whId = (string) $inv->warehouse_id;
            $dept = (string) ($inv->warehouse->department ?? '');
            $city = (string) ($inv->warehouse->city ?? '');
            $stock = (int) $inv->stock_available;

            $whIds[] = $whId;
            if ($dept !== '') {
                $deptKeys[] = mb_strtolower($dept);
            }

            $stockByWh[] = [
                'warehouse_id'      => $whId,
                'source_product_id' => (string) ($inv->source_product_id ?? $p->id),
                'name'              => $inv->warehouse->name ?? 'Bodega',
                'code'              => $inv->warehouse->code ?? '',
                'city'              => $city,
                'department'        => $dept,
                'dept_lower'        => mb_strtolower($dept),
                'is_central'        => empty($inv->warehouse->provider_id),
                'stock'             => $stock,
            ];
        }

        $cost   = (float) $p->cost_price_bob;
        $sug    = (float) $p->suggested_price_bob;
        $min    = (float) $p->min_price_bob;
        $max    = $p->max_price_bob !== null ? (float) $p->max_price_bob : null;
        $margin = $sug - $cost;
        $roi    = $cost > 0 ? round(($margin / $cost) * 100) : 0;

        return [
            'id'                  => (string) $p->id,
            'name'                => $p->name ?? '',
            'name_lower'          => mb_strtolower($p->name ?? ''),
            'sku'                 => $p->sku ?? '',
            'sku_lower'           => mb_strtolower($p->sku ?? ''),
            'internal_code'       => $p->internal_code ?? '',
            'internal_code_lower' => mb_strtolower($p->internal_code ?? ''),
            'description'         => $p->description ?? 'Producto verificado para distribución nacional con garantía y cobro contra entrega (COD).',
            'can_see_cost'        => $canSeeWholesaleCost,
            'cost_price_bob'      => $canSeeWholesaleCost ? $cost : null,
            'suggested_price_bob' => $sug,
            'min_price_bob'       => $min,
            'max_price_bob'       => $max,
            'margin_bob'          => $canSeeWholesaleCost ? $margin : null,
            'roi_percent'         => $canSeeWholesaleCost ? $roi : null,
            'weight_kg'           => (float) ($p->weight_kg ?? 0.5),
            'is_cod_available'    => (bool) $p->is_cod_available,
            'images'              => !empty($p->images) && is_array($p->images) ? array_values($p->images) : [],
            'attributes'          => $p->attributes ?? null,
            'category_id'         => (string) ($p->category_id ?? ''),
            'category_name'       => $p->category->name ?? 'General',
            'category_name_lower' => mb_strtolower($p->category->name ?? 'general'),
            'provider_id'         => (string) ($p->provider_id ?? ''),
            'provider_name'       => $p->provider?->company_or_store_name ?? $p->provider?->name ?? 'Megabodega Bolidrop',
            'provider_city'       => $p->provider?->city ?? 'Santa Cruz',
            'provider_phone'      => $p->provider?->phone ?? '',
            'warehouse_ids'       => array_values(array_unique($whIds)),
            'department_keys'     => array_values(array_unique($deptKeys)),
            'stock_by_wh'         => $stockByWh,
            'total_stock'         => array_sum(array_column($stockByWh, 'stock')),
        ];
    })->values();
@endphp

<script>
    window.__bolidropCatalog = {{ Js::from($catalogProductsJson) }};
</script>

<div class="space-y-8" x-data="{
    searchQuery: '',
    departmentFilter: 'all',
    warehouseIdFilter: 'all',
    categoryFilter: 'all',
    onlyInStock: false,
    copiedSku: null,
    cardSelectedWh: {},
    catalogItems: {{ Js::from($catalogProductsJson) }},
    warehousesList: {{ Js::from($warehousesListJson) }},
    departmentsList: {{ Js::from($departmentsListJson) }},

    get filteredWarehousesForSelect() {
        if (this.departmentFilter === 'all') {
            return this.warehousesList;
        }
        return this.warehousesList.filter(w => w.dept_lower === this.departmentFilter);
    },

    selectDepartment(deptKey) {
        this.departmentFilter = deptKey;
        if (this.warehouseIdFilter !== 'all' && deptKey !== 'all') {
            const currentWh = this.warehousesList.find(w => w.id === this.warehouseIdFilter);
            if (!currentWh || currentWh.dept_lower !== deptKey) {
                this.warehouseIdFilter = 'all';
            }
        }
    },

    onWarehouseSelectChange() {
        if (this.warehouseIdFilter !== 'all') {
            const wh = this.warehousesList.find(w => w.id === this.warehouseIdFilter);
            if (wh && wh.dept_lower) {
                this.departmentFilter = wh.dept_lower;
            }
        }
    },

    isProductVisible(id) {
        const item = this.catalogItems.find(i => i.id === String(id));
        if (!item) return true;

        const q = this.searchQuery.toLowerCase().trim();
        const matchesText = !q
            || item.name_lower.includes(q)
            || item.sku_lower.includes(q)
            || item.internal_code_lower.includes(q)
            || item.category_name_lower.includes(q)
            || item.stock_by_wh.some(w => (w.name || '').toLowerCase().includes(q) || (w.city || '').toLowerCase().includes(q));

        const matchesCat = this.categoryFilter === 'all' || item.category_id === String(this.categoryFilter);

        let matchingWhs = item.stock_by_wh;
        if (this.departmentFilter !== 'all') {
            matchingWhs = matchingWhs.filter(w => w.dept_lower === this.departmentFilter);
        }
        if (this.warehouseIdFilter !== 'all') {
            matchingWhs = matchingWhs.filter(w => w.warehouse_id === String(this.warehouseIdFilter));
        }

        const matchesLocation = (this.departmentFilter === 'all' && this.warehouseIdFilter === 'all')
            ? true
            : matchingWhs.length > 0;

        let matchesStock = true;
        if (this.onlyInStock) {
            matchesStock = (this.departmentFilter === 'all' && this.warehouseIdFilter === 'all')
                ? item.total_stock > 0
                : matchingWhs.some(w => w.stock > 0);
        }

        return matchesText && matchesCat && matchesLocation && matchesStock;
    },

    visibleCount() {
        return this.catalogItems.filter(i => this.isProductVisible(i.id)).length;
    },

    countByDepartment(deptKey) {
        if (deptKey === 'all') {
            return this.onlyInStock
                ? this.catalogItems.filter(i => i.total_stock > 0).length
                : this.catalogItems.length;
        }
        return this.catalogItems.filter(i => {
            const whs = i.stock_by_wh.filter(w => w.dept_lower === deptKey);
            if (whs.length === 0) return false;
            return this.onlyInStock ? whs.some(w => w.stock > 0) : true;
        }).length;
    },

    countByWarehouseId(whId) {
        return this.catalogItems.filter(i => {
            const wh = i.stock_by_wh.find(w => w.warehouse_id === String(whId));
            if (!wh) return false;
            return this.onlyInStock ? wh.stock > 0 : true;
        }).length;
    },

    activeWarehouseName() {
        if (this.warehouseIdFilter === 'all') return '';
        const wh = this.warehousesList.find(w => w.id === this.warehouseIdFilter);
        return wh ? wh.name : '';
    },

    activeDepartmentLabel() {
        if (this.departmentFilter === 'all') return '';
        const d = this.departmentsList.find(x => x.key === this.departmentFilter);
        return d ? d.label : this.departmentFilter;
    },

    getWarehousesForCard(productId) {
        const item = this.catalogItems.find(i => i.id === String(productId));
        if (!item) return [];
        let list = item.stock_by_wh || [];
        if (this.departmentFilter !== 'all') {
            list = list.filter(w => w.dept_lower === this.departmentFilter);
        }
        if (this.warehouseIdFilter !== 'all') {
            list = list.filter(w => w.warehouse_id === String(this.warehouseIdFilter));
        }
        if (this.onlyInStock) {
            list = list.filter(w => w.stock > 0);
        }
        return list;
    },

    getSelectedWhIdForCard(productId) {
        const list = this.getWarehousesForCard(productId);
        if (list.length === 0) return '';
        if (this.warehouseIdFilter !== 'all' && list.some(w => w.warehouse_id === String(this.warehouseIdFilter))) {
            return String(this.warehouseIdFilter);
        }
        const saved = this.cardSelectedWh[String(productId)];
        if (saved && list.some(w => w.warehouse_id === String(saved))) {
            return String(saved);
        }
        return String(list[0].warehouse_id);
    },

    getSelectedWhObjForCard(productId) {
        const list = this.getWarehousesForCard(productId);
        const whId = this.getSelectedWhIdForCard(productId);
        return list.find(w => w.warehouse_id === whId) || list[0] || null;
    },

    setSelectedWhForCard(productId, whId) {
        this.cardSelectedWh[String(productId)] = String(whId);
    },

    checkoutHref(productId) {
        const chosenWhObj = this.getSelectedWhObjForCard(productId);
        const targetProductId = chosenWhObj?.source_product_id || productId;
        let url = '{{ url("/checkout-demo") }}?product_id=' + encodeURIComponent(targetProductId);
        if (chosenWhObj?.warehouse_id) {
            url += '&warehouse_id=' + encodeURIComponent(chosenWhObj.warehouse_id);
        }
        return url;
    },

    hasActiveFilters() {
        return this.searchQuery !== ''
            || this.departmentFilter !== 'all'
            || this.warehouseIdFilter !== 'all'
            || this.categoryFilter !== 'all'
            || this.onlyInStock;
    },

    resetFilters() {
        this.searchQuery = '';
        this.departmentFilter = 'all';
        this.warehouseIdFilter = 'all';
        this.categoryFilter = 'all';
        this.onlyInStock = false;
    },

    copySku(sku) {
        navigator.clipboard.writeText(sku);
        this.copiedSku = sku;
        setTimeout(() => { if (this.copiedSku === sku) this.copiedSku = null; }, 1800);
    }
}">

    <x-page-header
        title="Catálogo Mayorista de Productos COD"
        subtitle="Catálogo unificado sin duplicados: cada producto concentra su inventario multi-almacén en tiempo real a nivel nacional."
        icon="fa-solid fa-boxes-stacked"
        badge="Megabodega Central Sincronizada">
        <x-slot:actions>
            <div class="flex items-center gap-2 flex-wrap">
                @if(auth()->check() && (auth()->user()->isProvider() || auth()->user()->isTenantAdmin()))
                    <a href="{{ url('/panel/proveedor#productos') }}" class="px-4 py-2.5 rounded-xl font-bold text-xs bg-white/15 hover:bg-white/25 text-white border border-white/25 flex items-center gap-2 transition">
                        <i class="fa-solid fa-warehouse text-amber-300"></i> Asignar Almacenes
                    </a>
                @endif
                <a href="{{ url('/checkout-demo') }}" class="btn-scarlet px-5 py-2.5 rounded-xl font-bold text-xs shadow-md flex items-center gap-2 transition">
                    <i class="fa-solid fa-bolt"></i> Crear Pedido COD
                </a>
            </div>
        </x-slot:actions>
    </x-page-header>

    <!-- Barra de Filtros Dinámicos Multi-Almacén (Búsqueda + Categoría + Departamento + Almacén Específico + Stock > 0) -->
    <div class="bg-white rounded-2xl p-4 space-y-3.5 border border-slate-200/90 shadow-sm !-mt-14 relative z-10">
        <!-- Fila 1: Buscador + Categoría + Almacén Específico + Solo con Stock -->
        <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center">
            <div class="relative md:col-span-4">
                <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                <input type="text" x-model="searchQuery" placeholder="Buscar producto, SKU, código o bodega..."
                    aria-label="Filtrar productos del catálogo"
                    class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-9 pr-8 py-2 text-xs text-[#0F172A] placeholder-slate-400 focus:bg-white focus:outline-none focus:border-[#4F46E5] focus:ring-2 focus:ring-[#4F46E5]/15 transition">
                <button type="button" x-show="searchQuery.length > 0" x-cloak @click="searchQuery = ''"
                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer"
                    title="Limpiar búsqueda">
                    <i class="fa-solid fa-circle-xmark text-xs"></i>
                </button>
            </div>

            <div class="md:col-span-3">
                <select x-model="categoryFilter" aria-label="Filtrar por categoría"
                    class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-[#0F172A] focus:bg-white focus:outline-none focus:border-[#4F46E5] transition cursor-pointer">
                    <option value="all">Todas las Categorías ({{ $categories->count() }})</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-3">
                <select x-model="warehouseIdFilter" @change="onWarehouseSelectChange()" aria-label="Filtrar por almacén específico"
                    class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-[#0F172A] focus:bg-white focus:outline-none focus:border-[#4F46E5] transition cursor-pointer">
                    <option value="all" x-text="'Todos los Almacenes (' + filteredWarehousesForSelect.length + ')'"></option>
                    <template x-for="wh in filteredWarehousesForSelect" :key="wh.id">
                        <option :value="wh.id" x-text="wh.name + ' (' + wh.code + ' • ' + wh.city + ') — ' + countByWarehouseId(wh.id) + ' prod.'"></option>
                    </template>
                </select>
            </div>

            <div class="md:col-span-2 flex justify-end">
                <label class="w-full flex items-center justify-center gap-2 px-3 py-2 rounded-xl border text-xs font-bold cursor-pointer select-none transition"
                    :class="onlyInStock ? 'bg-emerald-50 border-emerald-300 text-emerald-800 shadow-2xs' : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100'">
                    <input type="checkbox" x-model="onlyInStock" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                    <span>Solo stock &gt; 0</span>
                </label>
            </div>
        </div>

        <!-- Fila 2: Botones Dinámicos por Departamento (generados desde los almacenes activos de la BD) -->
        <div class="flex flex-wrap items-center gap-1.5 text-xs pt-2 border-t border-slate-100">
            <span class="text-slate-500 font-semibold mr-1 flex items-center gap-1">
                <i class="fa-solid fa-map-location-dot text-[#4F46E5]"></i>
                <span>Departamento:</span>
            </span>

            <button type="button" @click="selectDepartment('all')"
                :class="departmentFilter === 'all' ? 'bg-[#4F46E5] text-white border-[#4F46E5] shadow-xs font-bold' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-200 font-medium'"
                class="px-3 py-1.5 rounded-lg border cursor-pointer transition flex items-center gap-1.5">
                <span>Todos</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-mono"
                      :class="departmentFilter === 'all' ? 'bg-white/20 text-white' : 'bg-white text-slate-600'"
                      x-text="countByDepartment('all')"></span>
            </button>

            <template x-for="dept in departmentsList" :key="dept.key">
                <button type="button" @click="selectDepartment(dept.key)"
                    :class="departmentFilter === dept.key ? 'bg-[#4F46E5] text-white border-[#4F46E5] shadow-xs font-bold' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-200 font-medium'"
                    class="px-3 py-1.5 rounded-lg border cursor-pointer transition flex items-center gap-1.5">
                    <span x-text="dept.label"></span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-mono"
                          :class="departmentFilter === dept.key ? 'bg-white/20 text-white' : 'bg-white text-slate-600'"
                          x-text="countByDepartment(dept.key)"></span>
                </button>
            </template>
        </div>

        <!-- Barra de Estado de Filtros Activos -->
        <div x-show="hasActiveFilters()" x-cloak
             class="pt-2.5 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex flex-wrap items-center gap-2 text-slate-600">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-indigo-50 text-[#4F46E5] font-bold text-[11px] border border-indigo-200/80">
                    <i class="fa-solid fa-filter text-[10px]"></i>
                    <span x-text="visibleCount() + ' producto(s) único(s)'"></span>
                </span>
                <span x-show="departmentFilter !== 'all'" class="text-[11px] text-slate-500">
                    Depto: <strong class="text-[#0F172A]" x-text="activeDepartmentLabel()"></strong>
                </span>
                <span x-show="warehouseIdFilter !== 'all'" class="text-[11px] text-slate-500">
                    • Almacén: <strong class="text-[#0F172A]" x-text="activeWarehouseName()"></strong>
                </span>
                <span x-show="onlyInStock" class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                    Con stock disponible
                </span>
            </div>
            <button type="button" @click="resetFilters()"
                class="text-[11px] font-bold text-rose-600 hover:text-rose-700 flex items-center gap-1 cursor-pointer">
                <i class="fa-solid fa-rotate-left text-[10px]"></i> Restablecer filtros
            </button>
        </div>
    </div>

    <!-- Grid de Productos Únicos (#FFFFFF Surface) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
        @forelse($products as $product)
            @php
                $netMargin = $product->suggested_price_bob - $product->cost_price_bob;
                $roiPercent = $product->cost_price_bob > 0 ? round(($netMargin / $product->cost_price_bob) * 100) : 0;
                $activeInventories = $product->warehouseInventories->filter(fn ($i) => $i->warehouse && $i->warehouse->is_active)->values();
                $totalStockProd = (int) $activeInventories->sum('stock_available');
            @endphp
            <div x-show="isProductVisible('{{ $product->id }}')"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 scale-95"
                 x-transition:enter-end="opacity-100 scale-100"
                 class="interactive-card bg-[#FFFFFF] rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden flex flex-col hover:border-[#4F46E5] group">

                <!-- Showcase Visual del Producto (1 sola imagen compartida entre todos sus almacenes) -->
                <div class="relative bg-slate-50 h-60 flex items-center justify-center p-4 border-b border-slate-200 overflow-hidden cursor-pointer"
                     @click="$dispatch('open-product-modal', { id: '{{ $product->id }}', warehouseId: getSelectedWhIdForCard('{{ $product->id }}') })">
                    @if(!empty($product->images) && count($product->images) > 0)
                        <img src="{{ $product->images[0] }}" alt="{{ $product->name }}" loading="lazy" class="w-full h-full object-contain p-2 group-hover:scale-105 transition duration-300">
                    @else
                        <div class="w-24 h-24 rounded-2xl bg-indigo-50 border border-indigo-200/80 text-[#4F46E5] flex items-center justify-center text-4xl shadow-inner group-hover:scale-105 transition duration-300">
                            <i class="fa-solid fa-box-open"></i>
                        </div>
                    @endif

                    <span class="absolute top-3.5 left-3.5 bg-emerald-50 border border-emerald-200 text-emerald-700 text-[10px] font-bold px-2.5 py-0.5 rounded-full uppercase tracking-wider">
                        <i class="fa-solid fa-truck-fast mr-1"></i> Contra Entrega
                    </span>

                    <button type="button" @click.stop="copySku('{{ $product->sku }}')"
                        title="Clic para copiar SKU"
                        class="absolute top-3.5 right-3.5 bg-white hover:bg-indigo-50 border border-slate-200 hover:border-indigo-300 text-[#0F172A] font-mono font-bold text-[11px] px-2.5 py-0.5 rounded-lg shadow-2xs transition cursor-pointer flex items-center gap-1">
                        <span x-text="copiedSku === '{{ $product->sku }}' ? '¡Copiado!' : 'SKU: {{ $product->sku }}'">SKU: {{ $product->sku }}</span>
                        <i class="fa-regular text-[10px] text-[#4F46E5]" :class="copiedSku === '{{ $product->sku }}' ? 'fa-circle-check text-emerald-600' : 'fa-copy'"></i>
                    </button>

                    @if($activeInventories->count() > 0)
                        <span class="absolute bottom-3 left-3.5 bg-slate-900/85 text-white text-[10px] font-bold px-2.5 py-0.5 rounded-full backdrop-blur-xs flex items-center gap-1">
                            <i class="fa-solid fa-warehouse text-amber-300 text-[9px]"></i>
                            <span>{{ $activeInventories->count() }} {{ $activeInventories->count() === 1 ? 'almacén' : 'almacenes' }} • {{ $totalStockProd }} uds</span>
                        </span>
                    @endif
                </div>

                <!-- Detalles del Producto -->
                <div class="p-6 flex-grow space-y-4">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-[#4F46E5] font-heading">
                                    {{ $product->category->name ?? 'General' }}
                                </span>
                                @if($product->internal_code)
                                    <span class="text-[9px] font-mono font-bold bg-slate-100 text-slate-500 px-1.5 py-0.2 rounded border border-slate-200" title="Código Interno Bolidrop">
                                        {{ $product->internal_code }}
                                    </span>
                                @endif
                            </div>
                            <h3 class="text-lg font-bold text-[#0F172A] font-heading mt-0.5 group-hover:text-[#4F46E5] transition line-clamp-1 cursor-pointer"
                                @click="$dispatch('open-product-modal', { id: '{{ $product->id }}', warehouseId: getSelectedWhIdForCard('{{ $product->id }}') })">
                                {{ $product->name }}
                            </h3>
                        </div>
                        @if($canSeeWholesaleCost)
                            <span class="shrink-0 px-2 py-0.5 rounded-md bg-emerald-50 border border-emerald-200 text-emerald-700 font-mono font-extrabold text-[10px]" title="Retorno estimado sobre tu costo base">
                                +{{ $roiPercent }}% ROI
                            </span>
                        @endif
                    </div>

                    <p class="text-xs text-slate-500 line-clamp-2 leading-relaxed">
                        {{ $product->description }}
                    </p>

                    <!-- Precios & Desglose en BOB -->
                    <div class="bg-slate-50 p-4 rounded-xl border border-slate-200/80 space-y-2 text-xs">
                        @if($canSeeWholesaleCost)
                            <div class="flex justify-between items-center text-slate-500">
                                <span>Tu Costo Base (Proveedor):</span>
                                <span class="font-bold text-[#0F172A] font-mono">{{ number_format($product->cost_price_bob, 2) }} BOB</span>
                            </div>
                        @endif
                        <div class="flex justify-between items-center text-slate-500">
                            @if($product->max_price_bob !== null)
                                <span>Rango de Venta (Mín – Máx):</span>
                                <span class="font-bold text-slate-700 font-mono">{{ number_format($product->min_price_bob, 2) }} – {{ number_format($product->max_price_bob, 2) }} BOB</span>
                            @else
                                <span>Precio Mínimo de Venta:</span>
                                <span class="font-bold text-slate-700 font-mono">{{ number_format($product->min_price_bob, 2) }} BOB</span>
                            @endif
                        </div>
                        <div class="flex justify-between items-center pt-2 border-t border-slate-200 text-[#4F46E5] font-bold">
                            <span>Precio Sugerido Tienda:</span>
                            <span class="text-base font-extrabold font-mono text-[#0F172A]">{{ number_format($product->suggested_price_bob, 2) }} BOB</span>
                        </div>
                        @if(!$canSeeWholesaleCost)
                            <div class="pt-1 text-[10px] text-slate-500 flex items-center gap-1">
                                <i class="fa-solid fa-lock text-[#4F46E5]"></i>
                                <span>Costo base y ganancia exclusivos para Dropshippers verificados.</span>
                            </div>
                        @endif
                    </div>

                    <!-- Existencias Multi-Almacén en Lista Desplegable Directa -->
                    <div class="space-y-1.5 text-xs">
                        <div class="flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-slate-500 font-heading">
                            <span class="flex items-center gap-1">
                                <i class="fa-solid fa-warehouse text-[#4F46E5]"></i>
                                <span>Almacenes ({{ $activeInventories->count() }})</span>
                            </span>
                            <span class="font-mono text-slate-700">Total: {{ $totalStockProd }} uds</span>
                        </div>

                        @if($activeInventories->isNotEmpty())
                            <div class="relative">
                                <select
                                    :value="getSelectedWhIdForCard('{{ $product->id }}')"
                                    @change="setSelectedWhForCard('{{ $product->id }}', $event.target.value)"
                                    aria-label="Seleccionar almacén para {{ $product->name }}"
                                    class="w-full bg-white border border-slate-200 hover:border-[#4F46E5]/60 rounded-xl pl-3 pr-8 py-2 text-xs font-semibold text-[#0F172A] focus:outline-none focus:border-[#4F46E5] focus:ring-2 focus:ring-[#4F46E5]/15 transition cursor-pointer shadow-2xs">
                                    <template x-for="wh in getWarehousesForCard('{{ $product->id }}')" :key="wh.warehouse_id">
                                        <option :value="wh.warehouse_id"
                                                x-text="wh.name + ' (' + wh.department + ') — ' + wh.stock + ' uds'"></option>
                                    </template>
                                </select>
                            </div>

                            <template x-if="getSelectedWhObjForCard('{{ $product->id }}')">
                                <div class="flex items-center justify-between px-2.5 py-1.5 rounded-lg bg-indigo-50/60 border border-indigo-200/70 text-[11px]">
                                    <span class="flex items-center gap-1.5 text-slate-700 min-w-0">
                                        <span class="w-2 h-2 rounded-full shrink-0"
                                              :class="getSelectedWhObjForCard('{{ $product->id }}').stock > 0 ? 'bg-emerald-500' : 'bg-slate-300'"></span>
                                        <span class="truncate"
                                              x-text="(getSelectedWhObjForCard('{{ $product->id }}').city || getSelectedWhObjForCard('{{ $product->id }}').department) + (getSelectedWhObjForCard('{{ $product->id }}').code ? ' • ' + getSelectedWhObjForCard('{{ $product->id }}').code : '')"></span>
                                    </span>
                                    <span class="font-mono font-extrabold shrink-0 pl-2"
                                          :class="getSelectedWhObjForCard('{{ $product->id }}').stock > 0 ? 'text-emerald-700' : 'text-slate-400'"
                                          x-text="getSelectedWhObjForCard('{{ $product->id }}').stock + ' uds disp.'"></span>
                                </div>
                            </template>
                        @else
                            <div class="px-2.5 py-2 rounded-lg bg-amber-50/70 border border-amber-200 text-[11px] text-amber-800 flex items-center gap-1.5">
                                <i class="fa-solid fa-circle-info text-amber-500"></i>
                                <span>Sin almacenes asignados aún</span>
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Footer de Acción Directa con Deep-Link product_id (+ warehouse_id si está filtrado) -->
                <div class="p-4 bg-slate-50 border-t border-slate-200 flex items-center justify-between gap-2">
                    @if($canSeeWholesaleCost)
                        <div>
                            <div class="text-[10px] text-slate-400 uppercase font-bold">Ganancia Estimada</div>
                            <div class="text-sm font-extrabold font-mono text-emerald-600">
                                +{{ number_format($netMargin, 2) }} BOB
                            </div>
                        </div>
                    @else
                        <div>
                            <div class="text-[10px] text-slate-400 uppercase font-bold">Precio Referencial</div>
                            <div class="text-sm font-extrabold font-mono text-[#0F172A]">
                                {{ number_format($product->suggested_price_bob, 2) }} BOB
                            </div>
                        </div>
                    @endif

                    <div class="flex items-center gap-1.5">
                        @if(auth()->check() && (auth()->user()->isTenantAdmin() || auth()->user()->isSuperAdmin() || (auth()->user()->isProvider() && (string) auth()->id() === (string) $product->provider_id)))
                            <button type="button"
                                @click="$dispatch('open-product-warehouses-modal', { productId: '{{ $product->id }}' })"
                                title="Asignar o reasignar almacenes de este producto sin duplicar imágenes"
                                class="px-3 py-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold flex items-center gap-1 cursor-pointer transition">
                                <i class="fa-solid fa-warehouse"></i>
                            </button>
                        @endif
                        <a :href="checkoutHref('{{ $product->id }}')"
                           href="{{ url('/checkout-demo?product_id=' . $product->id) }}"
                           class="btn-scarlet px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-sm">
                            <i class="fa-solid fa-cart-arrow-down"></i>
                            <span>Vender Producto</span>
                        </a>
                    </div>
                </div>

            </div>
        @empty
            <div class="col-span-3 text-center py-16 text-slate-400 bg-white rounded-2xl border border-slate-200">
                <i class="fa-solid fa-box-open text-4xl mb-3 text-slate-400"></i>
                <p>No hay productos disponibles en el catálogo en este momento.</p>
            </div>
        @endforelse

        <!-- Estado Vacío cuando el filtro de búsqueda/departamento/almacén/categoría no tiene coincidencias -->
        <div x-show="visibleCount() === 0" x-cloak
             class="col-span-1 sm:col-span-2 lg:col-span-3 text-center py-14 px-6 bg-white rounded-2xl border border-slate-200/90 shadow-xs space-y-3">
            <div class="w-12 h-12 rounded-2xl bg-indigo-50 text-[#4F46E5] border border-indigo-200/80 flex items-center justify-center mx-auto text-xl">
                <i class="fa-solid fa-magnifying-glass-minus"></i>
            </div>
            <div class="space-y-1">
                <h3 class="text-base font-extrabold text-[#0F172A] font-heading">No encontramos productos con ese filtro</h3>
                <p class="text-xs text-slate-500 max-w-md mx-auto">
                    No hay productos que coincidan con el departamento, almacén, categoría o búsqueda seleccionada.
                </p>
            </div>
            <button type="button" @click="resetFilters()"
                class="px-4 py-2 rounded-xl bg-[#4F46E5] hover:bg-[#312E81] text-white font-bold text-xs shadow-xs transition cursor-pointer inline-flex items-center gap-1.5">
                <i class="fa-solid fa-rotate-left text-[10px]"></i>
                <span>Ver todos los productos</span>
            </button>
        </div>
    </div>

</div>

@if(auth()->check() && (auth()->user()->isProvider() || auth()->user()->isTenantAdmin() || auth()->user()->isSuperAdmin()))
    <x-product-warehouse-manager-modal />
@endif
@endsection
