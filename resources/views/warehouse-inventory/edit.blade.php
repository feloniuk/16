{{-- resources/views/warehouse-inventory/edit.blade.php --}}
@extends('layouts.app')

@section('title', 'Інвентаризація ' . $inventory->inventory_number)

@section('content')
@php
    $inProgress = $inventory->isInProgress();
    $branches = $inventory->items->pluck('inventoryItem.branch')->filter()->unique('id')->sortBy('name');
    $hasItemsWithoutBranch = $inventory->items->contains(fn ($item) => $item->inventoryItem?->branch === null);
@endphp
<div class="row justify-content-center">
    <div class="col-lg-12">
        <div class="stats-card p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
                <div class="min-w-0">
                    <h4 class="text-break">Інвентаризація {{ $inventory->inventory_number }}</h4>
                    <p class="text-muted mb-0">
                        Дата: {{ $inventory->inventory_date->format('d.m.Y') }} |
                        Створена: {{ $inventory->created_at->format('d.m.Y в H:i') }}
                    </p>
                </div>
                <div>
                    {!! $inventory->status_badge !!}
                </div>
            </div>

            @if(! $inProgress)
                <div class="alert alert-info">
                    <i class="bi bi-info-circle"></i>
                    <strong>Інформація:</strong> Ця інвентаризація вже завершена. Зміни не можливі.
                </div>
            @else
                <div class="alert alert-light border small">
                    «В системі» — залишок на момент створення інвентаризації. Після завершення до поточного залишку
                    буде застосовано різницю (фактично − в системі), тому видачі та надходження, зроблені під час підрахунку, не загубляться.
                </div>
            @endif

            <!-- Статистика -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3">
                    <div class="text-center p-3 bg-light rounded">
                        <div class="fs-4 fw-bold">{{ $inventory->items->count() }}</div>
                        <small class="text-muted">Всього позицій</small>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-center p-3 bg-success bg-opacity-10 rounded">
                        <div class="fs-4 fw-bold text-success" id="noDiscrepancyCount">
                            {{ $inventory->items->where('difference', 0)->count() }}
                        </div>
                        <small class="text-muted">Без розбіжностей</small>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-center p-3 bg-warning bg-opacity-10 rounded">
                        <div class="fs-4 fw-bold text-warning" id="discrepancyCount">
                            {{ $inventory->items->where('difference', '!=', 0)->count() }}
                        </div>
                        <small class="text-muted">З розбіжностями</small>
                    </div>
                </div>
                @if($inProgress)
                <div class="col-6 col-md-3">
                    <div class="text-center p-3 bg-info bg-opacity-10 rounded">
                        <button type="button" class="btn btn-sm btn-warning save-progress">
                            <i class="bi bi-save"></i> Зберегти прогрес
                        </button>
                        <small class="text-muted d-block mt-1" id="unsavedHint">Усе збережено</small>
                    </div>
                </div>
                @endif
            </div>

            <!-- Фільтри та пошук -->
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label for="searchItems" class="form-label">Пошук</label>
                    <input type="text" id="searchItems" class="form-control"
                           placeholder="Назва, код або філія...">
                </div>
                <div class="col-6 col-md-3">
                    <label for="filterStatus" class="form-label">Статус</label>
                    <select id="filterStatus" class="form-select">
                        <option value="">Всі позиції</option>
                        <option value="unchanged">Без розбіжностей</option>
                        <option value="discrepancy">З розбіжностями</option>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label for="filterBranch" class="form-label">Філія</label>
                    <select id="filterBranch" class="form-select">
                        <option value="">Всі філії</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                        @if($hasItemsWithoutBranch)
                            <option value="none">Без філії</option>
                        @endif
                    </select>
                </div>
                @if($inProgress)
                <div class="col-md-2">
                    <label class="form-label d-none d-md-block">Дії</label>
                    <button type="button" class="btn btn-sm btn-outline-warning w-100" id="fillFromSystem">
                        <i class="bi bi-arrow-repeat"></i> З системи
                    </button>
                </div>
                @endif
            </div>

            <!-- Таблиця товарів -->
            <div class="table-responsive">
                <table class="table table-hover table-stack">
                    <thead class="table-light">
                        <tr>
                            <th width="25%">Позиція</th>
                            <th width="10%">Філія</th>
                            <th width="10%">В системі</th>
                            <th width="15%">Фактично</th>
                            <th width="10%">Різниця</th>
                            <th width="20%">Примітка</th>
                            <th width="10%">Дії</th>
                        </tr>
                    </thead>
                    <tbody id="itemsTableBody">
                        @forelse($inventory->items as $item)
                        @php
                            $stock = $item->inventoryItem;
                            $branch = $stock?->branch;
                            $branchName = $branch?->name ?? ($stock?->isWarehouseItem() ? 'Склад' : 'Без філії');
                        @endphp
                        <tr class="inventory-row"
                            data-item-id="{{ $item->id }}"
                            data-branch-id="{{ $branch?->id ?? 'none' }}"
                            data-search="{{ mb_strtolower($stock?->equipment_type.' '.$stock?->inventory_number.' '.$branchName) }}">
                            <td class="stack-title">
                                <div>
                                    @if($stock)
                                        <strong>{{ $stock->equipment_type }}</strong>
                                        @if($stock->isArchived())
                                            <span class="badge bg-secondary">Архів</span>
                                        @endif
                                        @if($stock->inventory_number)
                                            <br><small class="text-muted">{{ $stock->inventory_number }}</small>
                                        @endif
                                        @if($stock->brand || $stock->model)
                                            <br><small class="text-muted">{{ $stock->brand }} {{ $stock->model }}</small>
                                        @endif
                                    @else
                                        <strong class="text-danger">Позицію видалено</strong>
                                        <br><small class="text-muted">Запис обладнання більше не існує — залишок не зміниться</small>
                                    @endif
                                </div>
                            </td>
                            <td data-label="Філія">
                                <span class="badge {{ $stock?->isWarehouseItem() ? 'bg-warning' : 'bg-primary' }} text-wrap">
                                    {{ $branchName }}
                                </span>
                            </td>
                            <td data-label="В системі">
                                <span class="badge bg-info system-quantity">{{ $item->system_quantity }}</span>
                                @if($stock?->unit)
                                    <small class="text-muted">{{ $stock->unit }}</small>
                                @endif
                                @if($inProgress && $stock && (int) $stock->quantity !== $item->system_quantity)
                                    <small class="text-muted d-block">зараз: {{ (int) $stock->quantity }}</small>
                                @endif
                            </td>
                            <td data-label="Фактично">
                                @if($inProgress)
                                    <input type="number" inputmode="numeric" class="form-control form-control-sm actual-quantity"
                                           value="{{ $item->actual_quantity }}"
                                           min="0" step="1"
                                           data-system="{{ $item->system_quantity }}"
                                           aria-label="Фактична кількість"
                                           style="max-width: 120px;">
                                @else
                                    <span class="badge bg-secondary">{{ $item->actual_quantity }}</span>
                                @endif
                            </td>
                            <td data-label="Різниця">
                                <span class="difference-badge" data-difference="{{ $item->difference }}">
                                    {!! $item->difference_status !!}
                                </span>
                            </td>
                            <td class="stack-full" data-label="Примітка">
                                @if($inProgress)
                                    <input type="text" class="form-control form-control-sm item-note"
                                           value="{{ $item->note }}" maxlength="500"
                                           aria-label="Примітка"
                                           placeholder="Примітка...">
                                @else
                                    {{ $item->note ?: '-' }}
                                @endif
                            </td>
                            <td class="stack-actions">
                                @if($inProgress)
                                    <button type="button" class="btn btn-sm btn-outline-success save-item" title="Зберегти">
                                        <i class="bi bi-check"></i> <span class="d-md-none">Зберегти</span>
                                    </button>
                                @else
                                    -
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">У цій інвентаризації немає позицій</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($inProgress)
            <div class="d-flex flex-wrap justify-content-between gap-2 mt-4">
                <a href="{{ route('warehouse-inventory.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i> Назад
                </a>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-warning save-progress">
                        <i class="bi bi-save"></i> Зберегти прогрес
                    </button>
                    <form method="POST" action="{{ route('warehouse-inventory.complete', $inventory) }}" id="completeForm" class="m-0">
                        @csrf
                        @method('PATCH')
                        {{-- Ще не збережений підрахунок іде разом із завершенням одним JSON-полем і застосовується в тій самій транзакції. --}}
                        <input type="hidden" name="selected_count" id="completeCountField" value="0">
                        <input type="hidden" name="items_json" id="completeItemsField" value="[]">
                        <button type="submit" class="btn btn-success">
                            <i class="bi bi-check-circle"></i> Завершити інвентаризацію
                        </button>
                    </form>
                </div>
            </div>
            @else
            <div class="d-flex flex-wrap justify-content-between gap-2 mt-4">
                <a href="{{ route('warehouse-inventory.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i> Назад до списку
                </a>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const inProgress = @json($inProgress);
    const itemsUrl = @json(route('warehouse-inventory.update-items', $inventory));
    const csrfToken = @json(csrf_token());
    const rows = Array.from(document.querySelectorAll('.inventory-row'));
    const searchInput = document.getElementById('searchItems');
    const filterStatus = document.getElementById('filterStatus');
    const filterBranch = document.getElementById('filterBranch');
    const unsavedHint = document.getElementById('unsavedHint');
    const completeForm = document.getElementById('completeForm');
    let saving = false;
    let completing = false;

    function rowDifference(row) {
        return parseInt(row.querySelector('.difference-badge').dataset.difference, 10) || 0;
    }

    function filterRows() {
        const term = searchInput.value.trim().toLowerCase();

        rows.forEach(row => {
            const difference = rowDifference(row);
            let visible = term === '' || row.dataset.search.includes(term);

            if (filterStatus.value === 'unchanged' && difference !== 0) {
                visible = false;
            } else if (filterStatus.value === 'discrepancy' && difference === 0) {
                visible = false;
            }

            if (filterBranch.value && row.dataset.branchId !== filterBranch.value) {
                visible = false;
            }

            row.style.display = visible ? '' : 'none';
        });
    }

    function updateStatistics() {
        const withDiscrepancy = rows.filter(row => rowDifference(row) !== 0).length;
        document.getElementById('noDiscrepancyCount').textContent = rows.length - withDiscrepancy;
        document.getElementById('discrepancyCount').textContent = withDiscrepancy;
    }

    function showDifference(row) {
        const input = row.querySelector('.actual-quantity');
        const badge = row.querySelector('.difference-badge');
        const difference = (parseInt(input.value, 10) || 0) - parseInt(input.dataset.system, 10);

        badge.dataset.difference = difference;
        badge.className = 'badge difference-badge ' + (difference > 0 ? 'bg-success' : difference < 0 ? 'bg-danger' : 'bg-light text-dark');
        badge.textContent = difference > 0 ? '+' + difference : String(difference);
        updateStatistics();
    }

    function dirtyRows() {
        return rows.filter(row => row.dataset.dirty === '1');
    }

    function markDirty(row, dirty) {
        row.dataset.dirty = dirty ? '1' : '';
        row.classList.toggle('table-warning', dirty);

        if (unsavedHint) {
            const count = dirtyRows().length;
            unsavedHint.textContent = count === 0 ? 'Усе збережено' : 'Не збережено: ' + count;
        }
    }

    /* Повертає рядки для відправки або null, якщо десь кількість не є цілим невід'ємним числом. */
    function collectLines(sourceRows, notify) {
        const lines = [];

        for (const row of sourceRows) {
            const input = row.querySelector('.actual-quantity');
            const value = input.value.trim();

            if (!/^\d+$/.test(value)) {
                input.classList.add('is-invalid');
                if (notify) {
                    row.style.display = '';
                    input.focus();
                    showNotification('error', 'Вкажіть фактичну кількість цілим невід\'ємним числом');
                }
                return null;
            }

            input.classList.remove('is-invalid');
            lines.push({
                id: Number(row.dataset.itemId),
                actual_quantity: Number(value),
                note: row.querySelector('.item-note').value,
            });
        }

        return lines;
    }

    function setSaveButtons(busy) {
        document.querySelectorAll('.save-progress').forEach(button => {
            button.disabled = busy;
            button.innerHTML = busy
                ? '<i class="bi bi-hourglass-split"></i> Збереження...'
                : '<i class="bi bi-save"></i> Зберегти прогрес';
        });
    }

    /* Один запит на всі змінені рядки, а не запит на кожну позицію. */
    function saveRows(sourceRows, notify) {
        if (saving || completing) {
            return Promise.resolve(false);
        }

        if (sourceRows.length === 0) {
            if (notify) {
                showNotification('warning', 'Немає змін для збереження');
            }
            return Promise.resolve(true);
        }

        const lines = collectLines(sourceRows, notify);
        if (lines === null) {
            return Promise.resolve(false);
        }

        saving = true;
        setSaveButtons(true);
        sourceRows.forEach(row => markDirty(row, false));

        return fetch(itemsUrl, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({ items: lines }),
        })
            .then(response => response.json().catch(() => ({})).then(data => ({ ok: response.ok, data })))
            .then(({ ok, data }) => {
                if (!ok || !data.success) {
                    const firstError = data.errors ? Object.values(data.errors)[0][0] : null;
                    showNotification('error', data.error || firstError || data.message || 'Помилка збереження');
                    sourceRows.forEach(row => markDirty(row, true));
                    return false;
                }

                if (notify) {
                    showNotification('success', data.message || 'Збережено');
                }
                return true;
            })
            .catch(() => {
                showNotification('error', 'Помилка збереження: перевірте з\'єднання');
                sourceRows.forEach(row => markDirty(row, true));
                return false;
            })
            .finally(() => {
                saving = false;
                setSaveButtons(false);
            });
    }

    function showNotification(type, message) {
        const alertClass = type === 'success' ? 'alert-success'
            : type === 'error' ? 'alert-danger'
            : type === 'warning' ? 'alert-warning' : 'alert-info';
        const alert = document.createElement('div');
        const text = document.createElement('span');
        const close = document.createElement('button');

        alert.className = `alert ${alertClass} alert-dismissible position-fixed top-0 start-50 translate-middle-x mt-3`;
        alert.style.zIndex = '9999';
        alert.style.maxWidth = 'calc(100vw - 1.5rem)';
        alert.style.width = 'max-content';
        text.textContent = message;
        close.type = 'button';
        close.className = 'btn-close';
        close.setAttribute('aria-label', 'Закрити');
        close.addEventListener('click', () => alert.remove());
        alert.append(text, close);
        document.body.appendChild(alert);

        setTimeout(() => alert.remove(), 4000);
    }

    searchInput.addEventListener('input', filterRows);
    filterStatus.addEventListener('change', filterRows);
    filterBranch.addEventListener('change', filterRows);

    if (!inProgress) {
        return;
    }

    rows.forEach(row => {
        row.querySelector('.actual-quantity').addEventListener('input', function () {
            showDifference(row);
            markDirty(row, true);
        });
        row.querySelector('.item-note').addEventListener('input', () => markDirty(row, true));
        row.querySelector('.save-item').addEventListener('click', () => saveRows([row], true));
    });

    document.querySelectorAll('.save-progress').forEach(button => {
        button.addEventListener('click', () => saveRows(dirtyRows(), true));
    });

    document.getElementById('fillFromSystem').addEventListener('click', function () {
        if (!confirm('Заповнити всі позиції системними даними? Поточний підрахунок буде втрачено.')) {
            return;
        }

        rows.forEach(row => {
            const input = row.querySelector('.actual-quantity');
            if (input.value !== input.dataset.system) {
                input.value = input.dataset.system;
                showDifference(row);
                markDirty(row, true);
            }
        });
        showNotification('success', 'Заповнено системними даними. Не забудьте зберегти.');
    });

    completeForm.addEventListener('submit', function (event) {
        if (saving) {
            event.preventDefault();
            showNotification('warning', 'Зачекайте, триває збереження, і натисніть ще раз');
            return;
        }

        const lines = collectLines(dirtyRows(), true);

        if (lines === null || !confirm('Завершити інвентаризацію? До залишків буде застосовано знайдені розбіжності.')) {
            event.preventDefault();
            return;
        }

        document.getElementById('completeItemsField').value = JSON.stringify(lines);
        document.getElementById('completeCountField').value = lines.length;
        completing = true;
    });

    window.addEventListener('pageshow', function () {
        completing = false;
    });

    window.addEventListener('beforeunload', function (event) {
        if (!completing && dirtyRows().length > 0) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    /* Автозбереження змінених рядків кожні 2 хвилини. */
    setInterval(() => saveRows(dirtyRows(), false), 120000);
});
</script>
@endpush
