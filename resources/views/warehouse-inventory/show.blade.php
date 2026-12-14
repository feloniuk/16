{{-- resources/views/warehouse-inventory/show.blade.php --}}
@extends('layouts.app')

@section('title', 'Інвентаризація ' . $inventory->inventory_number)

@section('content')
@php
    $branches = $inventory->items->pluck('inventoryItem.branch')->filter()->unique('id')->sortBy('name');
    $hasItemsWithoutBranch = $inventory->items->contains(fn ($item) => $item->inventoryItem?->branch === null);
    $branchLabel = fn ($item) => $item->inventoryItem?->branch?->name
        ?? ($item->inventoryItem === null ? 'Позицію видалено' : ($item->inventoryItem->isWarehouseItem() ? 'Склад' : 'Без філії'));
@endphp
@if(session('warning'))
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle"></i> {{ session('warning') }}
    </div>
@endif
<div class="row g-4">
    <div class="col-lg-8">
        <div class="stats-card p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
                <div class="min-w-0">
                    <h4 class="text-break">Інвентаризація {{ $inventory->inventory_number }}</h4>
                    <p class="text-muted mb-0">
                        Створена {{ $inventory->created_at->format('d.m.Y в H:i') }}
                        користувачем {{ $inventory->user?->name ?? '—' }}
                    </p>
                </div>
                <div>
                    {!! $inventory->status_badge !!}
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-md-6">
                    <h6 class="text-muted mb-2">Дата проведення</h6>
                    <p class="mb-0">{{ $inventory->inventory_date->format('d.m.Y') }}</p>
                </div>

                <div class="col-md-6">
                    <h6 class="text-muted mb-2">Кількість позицій</h6>
                    <p class="mb-0">
                        <span class="badge bg-info fs-6">{{ $inventory->items->count() }} позицій</span>
                    </p>
                </div>

                @if($inventory->notes)
                <div class="col-12">
                    <h6 class="text-muted mb-2">Примітки</h6>
                    <div class="bg-light p-3 rounded">
                        <p class="mb-0">{{ $inventory->notes }}</p>
                    </div>
                </div>
                @endif
            </div>

            <!-- Фільтри -->
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <input type="text" id="searchItems" class="form-control form-control-sm"
                           placeholder="Пошук по назві, коду або філії...">
                </div>
                <div class="col-md-3">
                    <select id="filterBranch" class="form-select form-select-sm">
                        <option value="">Всі філії</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                        @if($hasItemsWithoutBranch)
                            <option value="none">Без філії</option>
                        @endif
                    </select>
                </div>
                <div class="col-md-3">
                    <select id="filterDiscrepancy" class="form-select form-select-sm">
                        <option value="">Всі позиції</option>
                        <option value="0">Без розбіжностей</option>
                        <option value="positive">Надлишки</option>
                        <option value="negative">Нестачі</option>
                    </select>
                </div>
            </div>

            <h5 class="mb-3">Результати інвентаризації</h5>
            <div class="table-responsive">
                <table class="table table-striped table-hover table-stack">
                    <thead class="table-light">
                        <tr>
                            <th>Позиція</th>
                            <th>Філія</th>
                            <th>Кабінет</th>
                            <th>В системі</th>
                            <th>Фактично</th>
                            <th>Різниця</th>
                            <th>Примітка</th>
                        </tr>
                    </thead>
                    <tbody id="itemsTableBody">
                        @foreach($inventory->items as $item)
                        @php
                            $stock = $item->inventoryItem;
                        @endphp
                        <tr class="item-row {{ $item->difference != 0 ? 'table-warning' : '' }}"
                            data-branch-id="{{ $stock?->branch?->id ?? 'none' }}"
                            data-difference="{{ $item->difference }}"
                            data-search="{{ mb_strtolower($stock?->equipment_type . ' ' . $stock?->inventory_number . ' ' . $branchLabel($item)) }}">
                            <td class="stack-title">
                                <div>
                                    @if($stock)
                                        <strong>{{ $stock->equipment_type }}</strong>
                                        @if($stock->inventory_number)
                                            <br><small class="text-muted">{{ $stock->inventory_number }}</small>
                                        @endif
                                        @if($stock->brand || $stock->model)
                                            <br><small class="text-muted">{{ $stock->brand }} {{ $stock->model }}</small>
                                        @endif
                                    @else
                                        <strong class="text-danger">Позицію видалено</strong>
                                        <br><small class="text-muted">Запис обладнання більше не існує</small>
                                    @endif
                                </div>
                            </td>
                            <td data-label="Філія">
                                <span class="badge {{ $stock?->isWarehouseItem() ? 'bg-warning' : 'bg-primary' }} text-wrap">
                                    {{ $branchLabel($item) }}
                                </span>
                            </td>
                            <td data-label="Кабінет">{{ $stock?->room_number ?: '—' }}</td>
                            <td data-label="В системі">
                                {{ $item->system_quantity }}
                                @if($stock?->unit)
                                    <small class="text-muted">{{ $stock->unit }}</small>
                                @endif
                            </td>
                            <td data-label="Фактично">
                                {{ $item->actual_quantity }}
                                @if($stock?->unit)
                                    <small class="text-muted">{{ $stock->unit }}</small>
                                @endif
                            </td>
                            <td data-label="Різниця">{!! $item->difference_status !!}</td>
                            <td class="stack-full" data-label="Примітка">{{ $item->note ?: '-' }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="stats-card p-4">
            <h5 class="mb-3">Статистика</h5>

            <div class="row g-3">
                <div class="col-12">
                    <div class="text-center p-3 bg-light rounded">
                        <div class="fs-4 fw-bold">{{ $inventory->items->count() }}</div>
                        <small class="text-muted">Всього позицій</small>
                    </div>
                </div>

                <div class="col-6">
                    <div class="text-center p-2 bg-success bg-opacity-10 rounded">
                        <div class="fs-5 fw-bold text-success">{{ $inventory->items->where('difference', 0)->count() }}</div>
                        <small class="text-muted">Без розбіжностей</small>
                    </div>
                </div>

                <div class="col-6">
                    <div class="text-center p-2 bg-warning bg-opacity-10 rounded">
                        <div class="fs-5 fw-bold text-warning">{{ $inventory->items->where('difference', '!=', 0)->count() }}</div>
                        <small class="text-muted">З розбіжностями</small>
                    </div>
                </div>

                <div class="col-6">
                    <div class="text-center p-2 bg-info bg-opacity-10 rounded">
                        <div class="fs-6 fw-bold text-info">{{ $inventory->items->where('difference', '>', 0)->count() }}</div>
                        <small class="text-muted">Надлишки</small>
                    </div>
                </div>

                <div class="col-6">
                    <div class="text-center p-2 bg-danger bg-opacity-10 rounded">
                        <div class="fs-6 fw-bold text-danger">{{ $inventory->items->where('difference', '<', 0)->count() }}</div>
                        <small class="text-muted">Нестачі</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Статистика по філіях -->
        <div class="stats-card p-4 mt-4">
            <h5 class="mb-3">По філіях</h5>

            @php
                $branchGroups = $inventory->items->groupBy(fn ($item) => $branchLabel($item));
            @endphp

            <div class="list-group list-group-flush">
                @foreach($branchGroups as $branchName => $items)
                <div class="list-group-item px-0">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <strong>{{ $branchName }}</strong>
                            <br><small class="text-muted">{{ $items->count() }} позицій</small>
                        </div>
                        <div class="text-end">
                            @php
                                $discrepancies = $items->where('difference', '!=', 0)->count();
                            @endphp
                            @if($discrepancies > 0)
                                <span class="badge bg-warning">{{ $discrepancies }}</span>
                            @else
                                <span class="badge bg-success">✓</span>
                            @endif
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
        </div>

        <div class="stats-card p-4 mt-4">
            <h5 class="mb-3">Дії</h5>

            <div class="d-grid gap-2">
                @if($inventory->status === 'in_progress')
                    <a href="{{ route('warehouse-inventory.edit', $inventory) }}" class="btn btn-warning">
                        <i class="bi bi-pencil"></i> Продовжити інвентаризацію
                    </a>

                    <form method="POST" action="{{ route('warehouse-inventory.complete', $inventory) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn btn-success w-100"
                                onclick="return confirm('Завершити інвентаризацію? До залишків буде застосовано знайдені розбіжності.')">
                            <i class="bi bi-check-circle"></i> Завершити інвентаризацію
                        </button>
                    </form>

                    <form method="POST" action="{{ route('warehouse-inventory.destroy', $inventory) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger w-100"
                                onclick="return confirm('Скасувати інвентаризацію? Підрахунок буде видалено, залишки не зміняться.')">
                            <i class="bi bi-x-circle"></i> Скасувати інвентаризацію
                        </button>
                    </form>
                @endif

                <a href="{{ route('warehouse-inventory.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i> Назад до списку
                </a>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
// Пошук
document.getElementById('searchItems').addEventListener('input', function() {
    filterRows();
});

// Фільтр по філії
document.getElementById('filterBranch').addEventListener('change', function() {
    filterRows();
});

// Фільтр по розбіжностях
document.getElementById('filterDiscrepancy').addEventListener('change', function() {
    filterRows();
});

function filterRows() {
    const searchTerm = document.getElementById('searchItems').value.trim().toLowerCase();
    const branchFilter = document.getElementById('filterBranch').value;
    const discrepancyFilter = document.getElementById('filterDiscrepancy').value;
    const rows = document.querySelectorAll('.item-row');

    rows.forEach(row => {
        const searchData = row.dataset.search;
        const branchId = row.dataset.branchId;
        const difference = parseInt(row.dataset.difference, 10) || 0;

        let showRow = true;

        // Пошук
        if (searchTerm && !searchData.includes(searchTerm)) {
            showRow = false;
        }

        // Фільтр по філії
        if (branchFilter && branchId !== branchFilter) {
            showRow = false;
        }

        // Фільтр по розбіжностях
        if (discrepancyFilter === '0' && difference !== 0) {
            showRow = false;
        } else if (discrepancyFilter === 'positive' && difference <= 0) {
            showRow = false;
        } else if (discrepancyFilter === 'negative' && difference >= 0) {
            showRow = false;
        }

        row.style.display = showRow ? '' : 'none';
    });
}
</script>
@endpush