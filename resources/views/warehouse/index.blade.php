{{-- resources/views/warehouse/index.blade.php --}}
@extends('layouts.app')

@section('title', 'Склад')

@section('content')
<div x-data="{ filtersOpen: true }">
<!-- Кнопка показать/скрыть фильтры на мобильных -->
<button class="btn btn-outline-secondary d-md-none w-100 mb-3" type="button"
        @click="filtersOpen = !filtersOpen">
    <i class="bi bi-funnel"></i> Фільтри
</button>

<!-- Фільтр категорій -->
<div x-show="filtersOpen" id="filtersCollapse">
    <div class="stats-card p-4 mb-4">
        <h5 class="card-title mb-3">Категорії</h5>
        <div class="d-flex flex-wrap gap-2 mb-4">
            <a href="{{ request()->fullUrlWithQuery(['category' => 'all', 'page' => 1]) }}"
               class="btn {{ $activeCategory === 'all' ? 'btn-primary' : 'btn-outline-primary' }} btn-sm">
                Все категорії
            </a>
            @foreach($categories as $category)
                <a href="{{ request()->fullUrlWithQuery(['category' => $category, 'page' => 1]) }}"
                   class="btn {{ $activeCategory === $category ? 'btn-primary' : 'btn-outline-primary' }} btn-sm">
                    {{ ucfirst($category) }}
                </a>
            @endforeach
        </div>

        <!-- Додаткові фільтри -->
        <h5 class="card-title mb-3">Додаткові фільтри</h5>
        <form method="GET" action="{{ route('warehouse.index') }}" class="row g-3 align-items-end">
            <input type="hidden" name="category" value="{{ $activeCategory }}">
            @if($showArchived)
                <input type="hidden" name="archived" value="1">
            @endif

            <div class="col-12 col-md-6 col-lg-4">
                <label for="search" class="form-label">Пошук</label>
                <input type="text" name="search" id="search" class="form-control"
                       placeholder="Назва товару або код..."
                       value="{{ request('search') }}">
            </div>

            <div class="col-6 col-md-4 col-lg-2">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="low_stock" id="low_stock"
                           value="1" {{ request('low_stock') ? 'checked' : '' }}>
                    <label class="form-check-label" for="low_stock">
                        Мало на складі
                    </label>
                </div>
            </div>

            <div class="col-6 col-md-4 col-lg-2">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="hide_zero_stock" id="hide_zero_stock"
                           value="1" {{ request('hide_zero_stock') ? 'checked' : '' }}>
                    <label class="form-check-label" for="hide_zero_stock">
                        Приховати нульові
                    </label>
                </div>
            </div>

            <div class="col-6 col-md-4 col-lg-2">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-search"></i>
                    <span class="d-none d-lg-inline"> Пошук</span>
                </button>
            </div>

            @if(request()->hasAny(['search', 'low_stock', 'hide_zero_stock']))
            <div class="col-12 col-md-4 col-lg-1">
                <a href="{{ route('warehouse.index', ['category' => $activeCategory]) }}" class="btn btn-outline-secondary w-100">
                    <i class="bi bi-x"></i>
                    <span class="d-none d-lg-inline"> Скинути</span>
                </a>
            </div>
            @endif
        </form>
    </div>
</div>
</div>

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show" role="alert">
    <i class="bi bi-check-circle"></i> {{ session('success') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

@if(session('error'))
<div class="alert alert-danger alert-dismissible fade show" role="alert">
    <i class="bi bi-exclamation-triangle"></i> {{ session('error') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

@if($lowStockCount > 0 && ! $showArchived)
<div class="row mb-4">
    <div class="col">
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle"></i>
            <strong>Увага!</strong> {{ $lowStockCount }} найменувань з низькими залишками.
            <a href="{{ route('warehouse.index', ['low_stock' => 1]) }}" class="alert-link">Переглянути</a>
        </div>
    </div>
</div>
@endif

<div class="row mb-4">
    <div class="col">
        <div class="d-flex justify-content-between align-items-center">
            <h2>
                {{ $showArchived ? 'Архів складу' : 'Товари на складі' }} ({{ $items->total() }} найменувань)
                <span class="badge bg-info">Згруповано</span>
            </h2>
            <div>
                <div class="btn-group me-2" role="group" aria-label="Активні або архівні найменування">
                    <a href="{{ route('warehouse.index', ['category' => $activeCategory]) }}"
                       class="btn {{ $showArchived ? 'btn-outline-secondary' : 'btn-secondary' }}">
                        Активні
                    </a>
                    <a href="{{ route('warehouse.index', ['category' => $activeCategory, 'archived' => 1]) }}"
                       class="btn {{ $showArchived ? 'btn-secondary' : 'btn-outline-secondary' }}">
                        <i class="bi bi-archive"></i> Архів
                        @if($archivedCount > 0)
                            <span class="badge bg-light text-dark">{{ $archivedCount }}</span>
                        @endif
                    </a>
                </div>
                <a href="{{ route('warehouse-inventory.quick') }}" class="btn btn-warning me-2">
                    <i class="bi bi-clipboard-check"></i> Швидка інвентаризація
                </a>
                <button type="button" class="btn btn-info me-2" data-bs-toggle="modal" data-bs-target="#batchIssueModal">
                    <i class="bi bi-box-arrow-right"></i> Видати кілька позицій
                </button>
                <a href="{{ route('warehouse.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus"></i> Додати товар
                </a>
            </div>
        </div>
    </div>
</div>

<div class="stats-card">
    <div class="card-body p-0">
        @if($items->count() > 0)
            <div class="table-responsive">
                <table class="table table-hover table-sm table-stack mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="md:w-[44px]"></th>
                            <th>Найменування</th>
                            <th class="d-none d-md-table-cell">Категорія</th>
                            <th class="text-center md:w-[80px]">Залишок</th>
                            <th class="d-none d-lg-table-cell text-center">Поз.</th>
                            <th class="text-center md:w-[140px]">Дії</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($items as $item)
                        @php
                            $isLowStock = $item->total_quantity <= $item->min_quantity;
                        @endphp
                        <tr class="{{ $isLowStock ? 'table-warning' : '' }}">
                            <td class="text-center" data-label="Пріоритет">
                                <button type="button"
                                        class="btn btn-link p-2 priority-star {{ $item->is_priority ? 'text-warning' : 'text-muted' }}"
                                        data-equipment-type="{{ $item->equipment_type }}"
                                        data-priority="{{ $item->is_priority ? '1' : '0' }}"
                                        title="{{ $item->is_priority ? 'Прибрати з пріоритетних' : 'Зробити пріоритетним' }}"
                                        aria-label="Пріоритетний товар">
                                    <i class="bi {{ $item->is_priority ? 'bi-star-fill' : 'bi-star' }} fs-5"></i>
                                </button>
                            </td>
                            <td class="stack-title">
                                <div>
                                    <strong class="d-block">{{ $item->equipment_type }}</strong>
                                    <small class="text-muted d-md-none">{{ $item->unit }}</small>
                                </div>
                            </td>
                            <td class="d-none d-md-table-cell" data-label="Категорія">
                                <small>{{ $item->category ?? '-' }}</small>
                            </td>
                            <td class="text-center" data-label="Залишок">
                                <span class="badge {{ $isLowStock ? 'bg-warning text-dark' : 'bg-success' }}">
                                    {{ $item->total_quantity }}
                                </span>
                                @if($isLowStock)
                                    <br><i class="bi bi-exclamation-triangle text-warning" title="Низький залишок"></i>
                                @endif
                            </td>
                            <td class="d-none d-lg-table-cell text-center" data-label="Поз.">
                                <span class="badge bg-secondary">{{ $item->items_count }}</span>
                            </td>
                            <td class="stack-actions">
                                <div class="btn-group btn-group-sm" role="group">
                                    @if($item->items_count == 1)
                                        <a href="{{ route('warehouse.show', ['item' => explode(',', $item->item_ids)[0]]) }}"
                                           class="btn btn-outline-primary" title="Детально">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    @else
                                        <a href="{{ route('warehouse.show-by-name', ['name' => $item->equipment_type]) }}"
                                           class="btn btn-outline-primary" title="Детально">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    @endif
                                    @if($showArchived)
                                    <button type="submit" form="restoreForm{{ $loop->index }}" class="btn btn-outline-success" title="Відновити з архіву">
                                        <i class="bi bi-arrow-counterclockwise"></i>
                                    </button>
                                    @else
                                    @if($item->total_quantity > 0)
                                    <button type="button" class="btn btn-outline-info"
                                            onclick="showIssueModal('{{ addslashes($item->equipment_type) }}', {{ $item->total_quantity }}, '{{ addslashes($item->unit) }}')"
                                            title="Видати">
                                        <i class="bi bi-box-arrow-right"></i>
                                    </button>
                                    @endif
                                    <button type="button" class="btn btn-outline-success"
                                            onclick="showReceiptModal('{{ addslashes($item->equipment_type) }}')"
                                            title="Надходження">
                                        <i class="bi bi-box-arrow-in-left"></i>
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary archive-btn"
                                            data-equipment-type="{{ $item->equipment_type }}"
                                            data-quantity="{{ $item->total_quantity }}"
                                            data-unit="{{ $item->unit }}"
                                            title="В архів">
                                        <i class="bi bi-archive"></i>
                                    </button>
                                    @endif
                                </div>
                                @if($showArchived)
                                <form method="POST" action="{{ route('warehouse.restore-by-name') }}" id="restoreForm{{ $loop->index }}" class="d-none">
                                    @csrf
                                    <input type="hidden" name="equipment_type" value="{{ $item->equipment_type }}">
                                </form>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="text-center py-5">
                <i class="bi bi-box fs-1 text-muted"></i>
                @if($showArchived)
                <h5 class="text-muted mt-3">Архів порожній</h5>
                <p class="text-muted">Тут з'являться найменування, які ви перенесете в архів</p>
                @else
                <h5 class="text-muted mt-3">Товари не знайдені</h5>
                <p class="text-muted">Спробуйте змінити параметри пошуку або додайте новий товар</p>
                <a href="{{ route('warehouse.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus"></i> Додати товар
                </a>
                @endif
            </div>
        @endif
    </div>
</div>

<!-- Pagination -->
@if($items->total() > 0)
<div class="stats-card mt-4 p-3">
    <div class="d-flex justify-content-between align-items-center">
        <div>
            Показано {{ $items->firstItem() }} - {{ $items->lastItem() }}
            з {{ $items->total() }} найменувань
        </div>
        <div>
            {{ $items->withQueryString()->links('vendor.pagination.bootstrap-5') }}
        </div>
    </div>
</div>
@endif

<!-- Receipt Modal -->
<div class="modal fade" id="receiptModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('warehouse.receipt-by-name') }}">
                @csrf
                <input type="hidden" name="equipment_type" id="receiptEquipmentType">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-box-arrow-in-left text-success"></i> Надходження товару</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Товар</label>
                        <input type="text" class="form-control" id="receiptItemName" readonly>
                    </div>
                    <div class="mb-3">
                        <label for="receiptQuantity" class="form-label">Кількість <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="receiptQuantity" name="quantity" required min="1">
                    </div>
                    <div class="mb-3">
                        <label for="receiptDocument" class="form-label">Номер документа</label>
                        <input type="text" class="form-control" id="receiptDocument" name="document_number">
                    </div>
                    <div class="mb-3">
                        <label for="receiptNote" class="form-label">Примітка</label>
                        <textarea class="form-control" id="receiptNote" name="note" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Скасувати</button>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-box-arrow-in-left"></i> Зафіксувати надходження
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Issue Modal -->
<div class="modal fade" id="issueModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('warehouse.issue-by-name') }}">
                @csrf
                <input type="hidden" name="equipment_type" id="issueEquipmentType">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-box-arrow-right text-info"></i> Видача товару</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Товар</label>
                        <input type="text" class="form-control" id="issueItemName" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Доступно на складі</label>
                        <input type="text" class="form-control" id="issueAvailable" readonly>
                    </div>
                    <div class="mb-3">
                        <label for="issueQuantity" class="form-label">Кількість <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="issueQuantity" name="quantity" required min="1">
                    </div>
                    <div class="mb-3">
                        <label for="issuedTo" class="form-label">Кому видано</label>
                        <input type="text" class="form-control" id="issuedTo" name="issued_to"
                               placeholder="ПІБ отримувача">
                    </div>
                    <div class="mb-3">
                        <label for="issueNote" class="form-label">Примітка</label>
                        <textarea class="form-control" id="issueNote" name="note" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Скасувати</button>
                    <button type="submit" class="btn btn-info">
                        <i class="bi bi-box-arrow-right"></i> Видати
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Archive Modal -->
<div class="modal fade" id="archiveModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('warehouse.archive-by-name') }}">
                @csrf
                <input type="hidden" name="equipment_type" id="archiveEquipmentType">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-archive"></i> Перенести в архів</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">Найменування <strong id="archiveItemName"></strong> зникне зі списку складу, пошуку, видачі та заявок на закупівлю.</p>
                    <div class="alert alert-warning d-none" id="archiveStockWarning">
                        <i class="bi bi-exclamation-triangle"></i>
                        На складі ще є залишок: <strong id="archiveStock"></strong>. Він збережеться, але видати його можна буде лише після відновлення з архіву.
                    </div>
                    <p class="text-muted mb-0">Історія руху зберігається. Найменування можна відновити у вкладці «Архів».</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Скасувати</button>
                    <button type="submit" class="btn btn-dark">
                        <i class="bi bi-archive"></i> В архів
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('warehouse.partials.batch-issue-modal')
@endsection

@push('scripts')
<script>
function showReceiptModal(equipmentType) {
    document.getElementById('receiptEquipmentType').value = equipmentType;
    document.getElementById('receiptItemName').value = equipmentType;
    document.getElementById('receiptQuantity').value = '';
    document.getElementById('receiptDocument').value = '';
    document.getElementById('receiptNote').value = '';
    new bootstrap.Modal(document.getElementById('receiptModal')).show();
}

function showIssueModal(equipmentType, available, unit) {
    document.getElementById('issueEquipmentType').value = equipmentType;
    document.getElementById('issueItemName').value = equipmentType;
    document.getElementById('issueAvailable').value = available + ' ' + unit;
    document.getElementById('issueQuantity').max = available;
    document.getElementById('issueQuantity').value = '';
    document.getElementById('issuedTo').value = '';
    document.getElementById('issueNote').value = '';
    new bootstrap.Modal(document.getElementById('issueModal')).show();
}

document.querySelectorAll('.archive-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const quantity = parseInt(this.dataset.quantity, 10) || 0;
        document.getElementById('archiveEquipmentType').value = this.dataset.equipmentType;
        document.getElementById('archiveItemName').textContent = this.dataset.equipmentType;
        document.getElementById('archiveStock').textContent = quantity + ' ' + (this.dataset.unit || '');
        document.getElementById('archiveStockWarning').classList.toggle('d-none', quantity <= 0);
        new bootstrap.Modal(document.getElementById('archiveModal')).show();
    });
});

document.querySelectorAll('.priority-star').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const equipmentType = this.dataset.equipmentType;
        const newValue = this.dataset.priority === '1' ? '0' : '1';
        const icon = this.querySelector('i');
        this.disabled = true;

        fetch(`{{ route('warehouse.toggle-priority') }}`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({ equipment_type: equipmentType, is_priority: newValue === '1' }),
        })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    this.dataset.priority = newValue;
                    if (newValue === '1') {
                        this.classList.remove('text-muted');
                        this.classList.add('text-warning');
                        icon.classList.remove('bi-star');
                        icon.classList.add('bi-star-fill');
                        this.title = 'Прибрати з пріоритетних';
                    } else {
                        this.classList.remove('text-warning');
                        this.classList.add('text-muted');
                        icon.classList.remove('bi-star-fill');
                        icon.classList.add('bi-star');
                        this.title = 'Зробити пріоритетним';
                    }
                } else {
                    alert('Не вдалося оновити пріоритет товару');
                }
            })
            .catch(() => {
                alert('Не вдалося оновити пріоритет товару');
            })
            .finally(() => {
                this.disabled = false;
            });
    });
});

document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('low_stock').addEventListener('change', function() {
        this.form.submit();
    });
    document.getElementById('hide_zero_stock').addEventListener('change', function() {
        this.form.submit();
    });
});
</script>
@include('warehouse.partials.batch-issue-script')
@endpush

@push('styles')
<style>
.table td {
    vertical-align: middle;
}
</style>
@endpush
