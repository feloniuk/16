{{-- resources/views/warehouse-inventory/quick.blade.php --}}
@extends('layouts.app')

@section('title', 'Швидка інвентаризація')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-10">
        <div class="stats-card p-3 p-md-4">
            <div class="mb-4">
                <h4>Швидка інвентаризація складу</h4>
                <p class="text-muted mb-1">Оберіть товари та вкажіть фактичну кількість. Залишок одразу стане таким, як ви порахували.</p>
                <p class="text-muted small mb-0">
                    Архівні найменування з нульовим залишком
                    @if($withArchived)
                        показано. <a href="{{ route('warehouse-inventory.quick') }}">Сховати їх</a>
                    @else
                        приховано, архівні із залишком показуються завжди.
                        <a href="{{ route('warehouse-inventory.quick', ['with_archived' => 1]) }}">Показати архівні</a>
                    @endif
                </p>
            </div>

            <form method="POST" action="{{ route('warehouse-inventory.process-quick') }}" id="inventoryForm" novalidate>
                @csrf
                {{-- Позиції йдуть одним JSON-полем, щоб великий перелік не обрізався сервером (max_input_vars). --}}
                <input type="hidden" name="selected_count" id="selectedCountField" value="0">
                <input type="hidden" name="items_json" id="itemsJsonField" value="[]">

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="searchItems" class="form-label">Пошук товарів</label>
                        <input type="text" id="searchItems" class="form-control" placeholder="Введіть назву або код товару...">
                    </div>
                    <div class="col-md-6">
                        <div class="d-flex flex-wrap align-items-center gap-2 h-100 pt-md-4">
                            <button type="button" class="btn btn-sm btn-outline-primary" id="selectVisibleItems">
                                Обрати показані
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="clearSelectedItems">
                                Очистити
                            </button>
                            <span class="ms-md-auto">Обрано: <strong class="text-primary" id="selectedCount">0</strong></span>
                        </div>
                    </div>
                </div>

                @if($items->isEmpty())
                    <div class="text-center py-5">
                        <i class="bi bi-box-seam fs-1 text-muted"></i>
                        <h5 class="text-muted mt-3">Немає позицій для інвентаризації</h5>
                    </div>
                @else
                <div class="table-responsive quick-inventory-table" style="max-height: 500px; overflow-y: auto;">
                    <table class="table table-hover table-stack">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th width="50">
                                    <input type="checkbox" class="form-check-input" id="selectAllCheckbox" aria-label="Обрати показані">
                                </th>
                                <th>Код</th>
                                <th>Назва товару</th>
                                <th>Філія</th>
                                <th>Поточний залишок</th>
                                <th>Фактична кількість</th>
                                <th>Різниця</th>
                                <th>Примітка</th>
                            </tr>
                        </thead>
                        <tbody id="itemsTableBody">
                            @foreach($items as $item)
                            <tr class="item-row"
                                data-item-id="{{ $item->id }}"
                                data-search="{{ mb_strtolower($item->equipment_type.' '.$item->inventory_number.' '.$item->category.' '.$item->branch?->name) }}">
                                <td data-label="Вибрати">
                                    <input type="checkbox" class="form-check-input item-checkbox" value="{{ $item->id }}"
                                           aria-label="Обрати {{ $item->equipment_type }}">
                                </td>
                                <td data-label="Код"><code>{{ $item->inventory_number ?: '—' }}</code></td>
                                <td class="stack-title">
                                    <strong>{{ $item->equipment_type }}</strong>
                                    @if($item->isArchived())
                                        <span class="badge bg-secondary">Архів</span>
                                    @endif
                                    @if($item->category)
                                        <br><small class="text-muted">{{ $item->category }}</small>
                                    @endif
                                    @if($item->brand || $item->model)
                                        <br><small class="text-muted">{{ $item->brand }} {{ $item->model }}</small>
                                    @endif
                                </td>
                                <td data-label="Філія">
                                    <span class="badge {{ $item->isWarehouseItem() ? 'bg-warning' : 'bg-primary' }} text-wrap">
                                        {{ $item->branch?->name ?? ($item->isWarehouseItem() ? 'Склад' : 'Без філії') }}
                                    </span>
                                </td>
                                <td data-label="Поточний залишок">
                                    <span class="badge bg-info system-quantity">{{ (int) $item->quantity }}</span>
                                    @if($item->unit)
                                        <span class="small text-muted">{{ $item->unit }}</span>
                                    @endif
                                </td>
                                <td data-label="Фактична кількість">
                                    <input type="number" inputmode="numeric" class="form-control form-control-sm actual-quantity"
                                           min="0" step="1" value="{{ (int) $item->quantity }}"
                                           data-system="{{ (int) $item->quantity }}"
                                           aria-label="Фактична кількість" disabled>
                                </td>
                                <td data-label="Різниця">
                                    <span class="badge bg-light text-dark difference-badge">0</span>
                                </td>
                                <td class="stack-full" data-label="Примітка">
                                    <input type="text" class="form-control form-control-sm item-note" maxlength="500"
                                           placeholder="Примітка..." aria-label="Примітка" disabled>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif

                <hr>

                <div class="mb-4">
                    <label for="notes" class="form-label">Загальні примітки до інвентаризації</label>
                    <textarea name="notes" id="notes" class="form-control" rows="3"
                              placeholder="Додаткові примітки до інвентаризації...">{{ old('notes') }}</textarea>
                </div>

                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <a href="{{ route('warehouse-inventory.index') }}" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i> Скасувати
                    </a>
                    <button type="submit" class="btn btn-success" id="submitBtn" disabled>
                        <i class="bi bi-check-circle"></i> Завершити інвентаризацію
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('inventoryForm');
    const rows = Array.from(document.querySelectorAll('.item-row'));
    const searchInput = document.getElementById('searchItems');
    const selectAllCheckbox = document.getElementById('selectAllCheckbox');
    const selectedCount = document.getElementById('selectedCount');
    const submitBtn = document.getElementById('submitBtn');
    const restoredLines = @json(collect(old('items', []))->filter(fn ($line) => is_array($line) && isset($line['id']))->values());
    let formChanged = false;
    let submitting = false;

    function isVisible(row) {
        return row.style.display !== 'none';
    }

    function selectedRows() {
        return rows.filter(row => row.querySelector('.item-checkbox').checked);
    }

    function refreshTotals() {
        const count = selectedRows().length;
        selectedCount.textContent = count;
        submitBtn.disabled = count === 0;
    }

    function setSelected(row, selected) {
        row.querySelector('.item-checkbox').checked = selected;
        row.querySelector('.actual-quantity').disabled = !selected;
        row.querySelector('.item-note').disabled = !selected;
        row.classList.toggle('table-primary', selected);
    }

    function showDifference(row) {
        const input = row.querySelector('.actual-quantity');
        const badge = row.querySelector('.difference-badge');
        const difference = (parseInt(input.value, 10) || 0) - parseInt(input.dataset.system, 10);

        badge.className = 'badge difference-badge ' + (difference > 0 ? 'bg-success' : difference < 0 ? 'bg-danger' : 'bg-light text-dark');
        badge.textContent = difference > 0 ? '+' + difference : String(difference);
    }

    function selectVisible(selected) {
        rows.filter(isVisible).forEach(row => setSelected(row, selected));
        refreshTotals();
    }

    rows.forEach(row => {
        row.querySelector('.item-checkbox').addEventListener('change', function () {
            setSelected(row, this.checked);
            refreshTotals();
        });
        row.querySelector('.actual-quantity').addEventListener('input', () => showDifference(row));
    });

    searchInput.addEventListener('input', function () {
        const term = this.value.trim().toLowerCase();
        rows.forEach(row => {
            row.style.display = term === '' || row.dataset.search.includes(term) ? '' : 'none';
        });
    });

    document.getElementById('selectVisibleItems').addEventListener('click', () => selectVisible(true));
    document.getElementById('clearSelectedItems').addEventListener('click', function () {
        rows.forEach(row => setSelected(row, false));
        refreshTotals();
    });

    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function () {
            selectVisible(this.checked);
        });
    }

    form.addEventListener('change', function () {
        formChanged = true;
    });

    form.addEventListener('submit', function (event) {
        const lines = [];
        let invalidInput = null;

        selectedRows().forEach(row => {
            const input = row.querySelector('.actual-quantity');
            const value = input.value.trim();

            if (!/^\d+$/.test(value)) {
                invalidInput = invalidInput || input;
                input.classList.add('is-invalid');
                return;
            }

            input.classList.remove('is-invalid');
            lines.push({
                id: Number(row.dataset.itemId),
                actual_quantity: Number(value),
                note: row.querySelector('.item-note').value,
                system_quantity: Number(input.dataset.system),
            });
        });

        if (invalidInput || lines.length === 0) {
            event.preventDefault();
            if (invalidInput) {
                const invalidRow = invalidInput.closest('tr');
                invalidRow.style.display = '';
                invalidInput.focus();
                alert('Вкажіть фактичну кількість цілим невід\'ємним числом для всіх обраних позицій.');
            }
            return;
        }

        document.getElementById('itemsJsonField').value = JSON.stringify(lines);
        document.getElementById('selectedCountField').value = lines.length;
        submitting = true;
    });

    window.addEventListener('beforeunload', function (event) {
        if (formChanged && !submitting && selectedRows().length > 0) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input'));
        }
    });

    /* Після помилки сервера повертаємо вже введений підрахунок, щоб його не довелося повторювати. */
    restoredLines.forEach(line => {
        const row = rows.find(candidate => candidate.dataset.itemId === String(line.id));
        if (!row) {
            return;
        }
        setSelected(row, true);
        row.querySelector('.actual-quantity').value = line.actual_quantity ?? '';
        row.querySelector('.item-note').value = line.note ?? '';
        showDifference(row);
        formChanged = true;
    });

    refreshTotals();
});
</script>
@endpush

@push('styles')
<style>
.quick-inventory-table {
    border: 1px solid #dee2e6;
    border-radius: 0.375rem;
}

.quick-inventory-table .sticky-top {
    position: sticky;
    top: 0;
    z-index: 10;
}

.item-row.table-primary .actual-quantity,
.item-row.table-primary .item-note {
    background-color: rgba(13, 110, 253, 0.1);
    border-color: #0d6efd;
}

.difference-badge {
    min-width: 40px;
    display: inline-block;
    text-align: center;
}

@media (max-width: 767.98px) {
    .quick-inventory-table {
        border: 0;
    }
}
</style>
@endpush
