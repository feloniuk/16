@extends('layouts.app')

@section('title', 'Інвентар')

@section('content')
<div x-data="{ filtersOpen: true }">
<!-- Кнопка показать/скрыть фильтры на мобильных -->
<button class="btn btn-outline-secondary d-md-none w-100 mb-3" type="button"
        @click="filtersOpen = !filtersOpen">
    <i class="bi bi-funnel"></i> Фільтри
</button>

<!-- Форма фильтров -->
<div x-show="filtersOpen" id="filtersCollapse">
    <div class="stats-card p-4 mb-4">
        <form method="GET" action="{{ route('inventory.index') }}" class="row g-3 align-items-end">
            <div class="col-12 col-md-6 col-lg-2">
                <label for="branch_id" class="form-label">Філія</label>
                <select name="branch_id" id="branch_id" class="form-select">
                    <option value="">Всі філії</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}" {{ request('branch_id') == $branch->id ? 'selected' : '' }}>
                            {{ $branch->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-6 col-lg-2">
                <label for="room_number" class="form-label">Кабінет</label>
                <input type="text" name="room_number" id="room_number"
                       class="form-control" placeholder="Номер кабінету"
                       value="{{ request('room_number') }}">
            </div>

            <div class="col-12 col-md-6 col-lg-2">
                <label for="balance_code" class="form-label">Код балансу</label>
                <select name="balance_code" id="balance_code" class="form-select">
                    <option value="">Всі коди</option>
                    @foreach($balanceCodes as $code)
                        <option value="{{ $code }}" {{ request('balance_code') === $code ? 'selected' : '' }}>
                            {{ Str::limit($code, 30) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-6 col-lg-3">
                <label for="equipment_type" class="form-label">Найменування</label>
                <input type="text" name="equipment_type" id="equipment_type"
                       class="form-control" placeholder="Пошук по найменуванню"
                       value="{{ request('equipment_type') }}">
            </div>

            <div class="col-12 col-md-6 col-lg-2">
                <label for="search" class="form-label">Загальний пошук</label>
                <input type="text" name="search" id="search" class="form-control"
                       placeholder="Інв.номер, серійний номер..."
                       value="{{ request('search') }}">
            </div>

            <div class="col-6 col-md-3 col-lg-1">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-search"></i>
                </button>
            </div>

            @if(request()->hasAny(['branch_id', 'room_number', 'balance_code', 'equipment_type', 'search', 'group_view']))
            <div class="col-6 col-md-3">
                <a href="{{ route('inventory.index') }}" class="btn btn-outline-secondary w-100">
                    <i class="bi bi-x"></i>
                </a>
            </div>
            @endif

            <div class="col-12">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="group_view" value="1"
                           id="group_view" {{ request('group_view') ? 'checked' : '' }}>
                    <label class="form-check-label" for="group_view">
                        Групувати за типом обладнання
                    </label>
                </div>
            </div>

            <div class="col-12">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="toggleAdvancedSearch">
                    <i class="bi bi-funnel-fill"></i> Розширений пошук
                </button>
            </div>

            <!-- Розширений пошук (Advanced Search) -->
            <div class="col-12" id="advancedSearchContainer" style="display: none;">
                <div class="card mt-3">
                    <div class="card-header bg-light">
                        <h6 class="mb-0">
                            <i class="bi bi-funnel-fill"></i> Розширені фільтри
                            <small class="text-muted">(дозволяє виключати/включати конкретні значення)</small>
                        </h6>
                    </div>
                    <div class="card-body">
                        <div id="advancedFilters"></div>
                        <button type="button" class="btn btn-sm btn-success mt-2" id="addAdvancedFilter">
                            <i class="bi bi-plus-circle"></i> Додати фільтр
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>
</div>

<!-- Статистика фільтрації -->
@if(request()->hasAny(['branch_id', 'balance_code', 'equipment_type', 'room_number', 'search']))
<div class="row mb-3">
    <div class="col">
        <div class="alert alert-info d-flex justify-content-between align-items-center">
            <div>
                <i class="bi bi-funnel"></i>
                <strong>Результати фільтрації:</strong> 
                знайдено <strong>{{ $filteredStats['total_items'] }}</strong> позицій, 
                загальна кількість: <strong>{{ $filteredStats['total_quantity'] }}</strong> од.
            </div>
            <a href="{{ route('inventory.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-x"></i> Очистити фільтри
            </a>
        </div>
    </div>
</div>
@endif

<!-- Заголовок та кнопки -->
<div class="row mb-4">
    <div class="col">
        <div class="d-flex justify-content-between align-items-center">
            <h2>
                Інвентар ({{ $inventory->total() }})
                @if(request('group_view'))
                    <span class="badge bg-info">Групований вигляд</span>
                @endif
            </h2>
            <div>
                <a href="{{ route('inventory.export', request()->all()) }}" 
                class="btn btn-outline-success me-2">
                    <i class="bi bi-file-earmark-excel"></i> Експорт
                </a>
                @if(in_array(Auth::user()->role, ['admin', 'warehouse_keeper']))
                <a href="{{ route('inventory-audits.index') }}" class="btn btn-outline-primary me-2">
                    <i class="bi bi-clipboard-check"></i> Обхід кабінетів
                </a>
                @endif
                <a href="{{ route('inventory.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus"></i> Додати обладнання
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Пагінація -->
@if($inventory->total() > 0)
<div class="stats-card mb-4 p-3">
    <div class="d-flex justify-content-between align-items-center">
        <div>
            Показано {{ $inventory->firstItem() }} - {{ $inventory->lastItem() }} 
            з {{ $inventory->total() }} записів
        </div>
        <div>
            {{ $inventory->withQueryString()->links('vendor.pagination.bootstrap-5') }}
        </div>
    </div>
</div>
@endif

<!-- Таблиця інвентарю -->
<div class="stats-card">
    <div class="card-body p-0">
        @if($inventory->count() > 0)
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-0 table-stack">
                    <thead class="table-light">
                        <tr>
                            <th class="d-none d-md-table-cell" style="width: 100px;">Інв. №</th>
                            <th class="d-none d-lg-table-cell">Код балансу</th>
                            <th>Найменування</th>
                            <th class="d-none d-md-table-cell">Філія</th>
                            <th class="d-none d-lg-table-cell">Кабінет</th>
                            <th class="text-center" style="width: 80px;">К-сть</th>
                            <th class="d-none d-md-table-cell">Од.</th>
                            <th class="text-center" style="width: 90px;">Дії</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($inventory as $item)
                        <tr>
                            <td class="d-none d-md-table-cell" data-label="Інв. №">
                                <code class="d-block" style="font-size: 0.75rem;">{{ $item->inventory_number }}</code>
                            </td>
                            <td class="d-none d-lg-table-cell" data-label="Код балансу">
                                <small class="text-muted">{{ Str::limit($item->balance_code, 20) }}</small>
                            </td>
                            <td class="stack-title">
                                <div>
                                    <strong class="d-block">{{ $item->equipment_type }}</strong>
                                    @if($item->brand || $item->model)
                                        <small class="text-muted d-block">{{ $item->brand }} {{ $item->model }}</small>
                                    @endif
                                    @if($item->serial_number)
                                        <small class="text-muted d-block d-md-none">S/N: {{ Str::limit($item->serial_number, 15) }}</small>
                                    @endif
                                    <small class="text-muted d-md-none stack-hide">{{ $item->branch->name }}, каб. {{ $item->room_number }}</small>
                                </div>
                            </td>
                            <td class="d-none d-md-table-cell" data-label="Філія">
                                <small class="badge bg-light text-dark">{{ $item->branch->name }}</small>
                            </td>
                            <td class="d-none d-lg-table-cell" data-label="Кабінет">
                                <small>{{ $item->room_number }}</small>
                            </td>
                            <td class="text-center" data-label="К-сть">
                                <span class="badge bg-primary">{{ $item->quantity }}</span>
                            </td>
                            <td class="d-none d-md-table-cell" data-label="Од.">
                                <small>{{ $item->unit }}</small>
                            </td>
                            <td class="stack-actions">
                                <div class="btn-group btn-group-sm" role="group">
                                    <a href="{{ route('inventory.show', $item) }}"
                                       class="btn btn-outline-primary" title="Перегляд">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <a href="{{ route('inventory.edit', $item) }}"
                                       class="btn btn-outline-warning" title="Редагувати">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <a href="{{ route('inventory.transfer-form', $item) }}"
                                       class="btn btn-outline-info" title="Переміщення">
                                        <i class="bi bi-arrow-left-right"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="text-center py-5">
                <i class="bi bi-inbox fs-1 text-muted"></i>
                <h5 class="text-muted mt-3">Обладнання не знайдено</h5>
                <p class="text-muted">Спробуйте змінити параметри пошуку</p>
                <a href="{{ route('inventory.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus"></i> Додати обладнання
                </a>
            </div>
        @endif
    </div>
</div>

<!-- Друга пагінація -->
@if($inventory->total() > 0)
<div class="stats-card mt-4 p-3">
    <div class="d-flex justify-content-between align-items-center">
        <div>
            Показано {{ $inventory->firstItem() }} - {{ $inventory->lastItem() }} 
            з {{ $inventory->total() }} записів
        </div>
        <div>
            {{ $inventory->withQueryString()->links('vendor.pagination.bootstrap-5') }}
        </div>
    </div>
</div>
@endif

<!-- Статистика по типах -->
@if($equipmentStats->count() > 0)
<div class="row g-4 mt-4">
    <div class="col-12">
        <div class="stats-card p-4">
            <h5 class="mb-3">Топ-10 найменувань</h5>
            <div class="table-responsive">
                <table class="table table-sm table-stack">
                    <thead>
                        <tr>
                            <th>Найменування</th>
                            <th>Код балансу</th>
                            <th>Позицій</th>
                            <th>Загальна к-сть</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($equipmentStats->take(10) as $stat)
                        <tr>
                            <td class="stack-title">
                                <a href="{{ route('inventory.index', ['equipment_type' => $stat->equipment_type]) }}">
                                    {{ $stat->equipment_type }}
                                </a>
                            </td>
                            <td data-label="Код балансу"><small class="text-muted">{{ Str::limit($stat->balance_code, 30) }}</small></td>
                            <td data-label="Позицій"><span class="badge bg-info">{{ $stat->count }}</span></td>
                            <td data-label="Загальна к-сть"><span class="badge bg-primary">{{ $stat->total_qty }}</span></td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endif
@endsection



@push('styles')
<style>
.table td {
    vertical-align: middle;
}
.advanced-filter-row {
    margin-bottom: 10px;
    padding: 10px;
    border: 1px solid #dee2e6;
    border-radius: 5px;
    background-color: #f8f9fa;
}
</style>
@endpush

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    let filterIndex = 0;
    const branches = @json($branches);
    const balanceCodes = @json($balanceCodes);

    // Toggle advanced search visibility
    document.getElementById('toggleAdvancedSearch').addEventListener('click', function() {
        const container = document.getElementById('advancedSearchContainer');
        if (container.style.display === 'none') {
            container.style.display = 'block';
            this.innerHTML = '<i class="bi bi-funnel-fill"></i> Приховати розширений пошук';
        } else {
            container.style.display = 'none';
            this.innerHTML = '<i class="bi bi-funnel-fill"></i> Розширений пошук';
        }
    });

    // Add new filter
    document.getElementById('addAdvancedFilter').addEventListener('click', function() {
        addFilterRow();
    });

    function createValueInput(field, value, index) {
        if (field === 'branch_id') {
            // Для филіалів - select з їхніми ID
            return `
                <select name="advanced_filters[${index}][value]" class="form-control form-control-sm filter-value">
                    <option value="">Оберіть філію...</option>
                    ${branches.map(b => `<option value="${b.id}" ${String(value) === String(b.id) ? 'selected' : ''}>${b.name}</option>`).join('')}
                </select>
            `;
        } else {
            // Для інших полів - текстовое поле
            return `
                <input type="text" name="advanced_filters[${index}][value]"
                       class="form-control form-control-sm filter-value"
                       placeholder="Значення..."
                       value="${value}">
            `;
        }
    }

    function addFilterRow(field = '', operator = 'and', value = '') {
        const currentIndex = filterIndex; // Захопити індекс для замикання

        const filterHtml = `
            <div class="advanced-filter-row" id="filter-${currentIndex}">
                <div class="row g-2 align-items-center">
                    <div class="col-md-1">
                        <select name="advanced_filters[${currentIndex}][operator]" class="form-select form-select-sm">
                            <option value="and" ${operator === 'and' ? 'selected' : ''}>І (AND)</option>
                            <option value="not" ${operator === 'not' ? 'selected' : ''}>НЕ (NOT)</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="advanced_filters[${currentIndex}][field]" class="form-select form-select-sm filter-field">
                            <option value="">Оберіть поле...</option>
                            <option value="branch_id" ${field === 'branch_id' ? 'selected' : ''}>Філія</option>
                            <option value="room_number" ${field === 'room_number' ? 'selected' : ''}>Кабінет</option>
                            <option value="balance_code" ${field === 'balance_code' ? 'selected' : ''}>Код балансу</option>
                            <option value="equipment_type" ${field === 'equipment_type' ? 'selected' : ''}>Найменування</option>
                            <option value="brand" ${field === 'brand' ? 'selected' : ''}>Бренд</option>
                            <option value="model" ${field === 'model' ? 'selected' : ''}>Модель</option>
                            <option value="serial_number" ${field === 'serial_number' ? 'selected' : ''}>Серійний номер</option>
                            <option value="inventory_number" ${field === 'inventory_number' ? 'selected' : ''}>Інвентарний номер</option>
                        </select>
                    </div>
                    <div class="col-md-7" id="value-input-${currentIndex}">
                        ${createValueInput(field, value, currentIndex)}
                    </div>
                    <div class="col-md-1">
                        <button type="button" class="btn btn-sm btn-danger remove-filter">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </div>
            </div>
        `;

        document.getElementById('advancedFilters').insertAdjacentHTML('beforeend', filterHtml);

        // Отримуємо контейнер фільтра
        const filterRow = document.getElementById(`filter-${currentIndex}`);

        // Знаходимо select поля всередині цього контейнера
        const fieldSelect = filterRow.querySelector('.filter-field');

        // Знаходимо контейнер для значення
        const valueContainer = filterRow.querySelector(`#value-input-${currentIndex}`);

        // Вешаємо listener на change поля
        fieldSelect.addEventListener('change', function() {
            const newField = this.value;
            valueContainer.innerHTML = createValueInput(newField, '', currentIndex);
        });

        // Вешаємо listener на remove кнопку
        const removeBtn = filterRow.querySelector('.remove-filter');
        removeBtn.addEventListener('click', function() {
            filterRow.remove();
        });

        filterIndex++;
    }

    // Load existing filters from URL if any
    const urlParams = new URLSearchParams(window.location.search);
    const existingFilters = [];
    let i = 0;
    while (urlParams.has(`advanced_filters[${i}][field]`)) {
        existingFilters.push({
            field: urlParams.get(`advanced_filters[${i}][field]`),
            operator: urlParams.get(`advanced_filters[${i}][operator]`) || 'and',
            value: urlParams.get(`advanced_filters[${i}][value]`) || ''
        });
        i++;
    }

    if (existingFilters.length > 0) {
        document.getElementById('advancedSearchContainer').style.display = 'block';
        document.getElementById('toggleAdvancedSearch').innerHTML = '<i class="bi bi-funnel-fill"></i> Приховати розширений пошук';
        existingFilters.forEach(filter => {
            addFilterRow(filter.field, filter.operator, filter.value);
        });
    }
});
</script>
@endpush