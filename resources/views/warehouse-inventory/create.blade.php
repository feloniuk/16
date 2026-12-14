{{-- resources/views/warehouse-inventory/create.blade.php --}}
@extends('layouts.app')

@section('title', 'Нова інвентаризація')

@section('content')
@php
    $selectedItemIds = collect(old('items', []))->map(fn ($id) => (int) $id)->all();
    $scope = old('scope', 'selected');
@endphp
<div class="row justify-content-center">
    <div class="col-lg-10">
        <div class="stats-card p-3 p-md-4">
            <div class="mb-4">
                <h4>Нова інвентаризація</h4>
                <p class="text-muted mb-0">Оберіть позиції для перевірки. Фактичну кількість ви вкажете на наступному кроці.</p>
            </div>

            @if($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0 ps-3">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('warehouse-inventory.store') }}" id="inventoryCreateForm">
                @csrf
                {{-- Перші поля форми: навіть якщо сервер обріже завелику форму, вони дійдуть і обрізання буде помічено. --}}
                <input type="hidden" name="selected_count" id="selectedCountField" value="" disabled>
                <input type="hidden" name="items_json" id="itemsJsonField" value="" disabled>
                <input type="hidden" name="with_archived" value="{{ $withArchived ? 1 : 0 }}">

                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label for="inventory_date" class="form-label">Дата проведення <span class="text-danger">*</span></label>
                        <input type="date" name="inventory_date" id="inventory_date"
                               class="form-control @error('inventory_date') is-invalid @enderror"
                               value="{{ old('inventory_date', now()->toDateString()) }}" required>
                    </div>
                    <div class="col-md-8">
                        <label for="notes" class="form-label">Примітки</label>
                        <textarea name="notes" id="notes" rows="1"
                                  class="form-control @error('notes') is-invalid @enderror"
                                  placeholder="Додаткові примітки до інвентаризації...">{{ old('notes') }}</textarea>
                    </div>
                </div>

                <fieldset class="mb-4">
                    <legend class="form-label fs-6">Що перевіряємо</legend>
                    <div class="d-flex flex-column gap-2">
                        <label class="form-check mb-0">
                            <input type="radio" class="form-check-input inventory-scope" name="scope" value="selected" @checked($scope === 'selected')>
                            <span class="form-check-label">Обрані вручну позиції</span>
                        </label>
                        <label class="form-check mb-0">
                            <input type="radio" class="form-check-input inventory-scope" name="scope" value="warehouse"
                                   @checked($scope === 'warehouse') @disabled($warehouseCount === 0)>
                            <span class="form-check-label">Увесь склад <span class="text-muted">({{ $warehouseCount }} поз.)</span></span>
                        </label>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <label class="form-check mb-0">
                                <input type="radio" class="form-check-input inventory-scope" name="scope" value="category"
                                       @checked($scope === 'category') @disabled($warehouseCategories->isEmpty())>
                                <span class="form-check-label">Категорія складу</span>
                            </label>
                            <select name="category" id="scopeCategory" class="form-select form-select-sm w-auto mw-100 @error('category') is-invalid @enderror"
                                    aria-label="Категорія складу" @disabled($warehouseCategories->isEmpty())>
                                @foreach($warehouseCategories as $categoryName => $categoryCount)
                                    <option value="{{ $categoryName }}" @selected(old('category') === $categoryName)>{{ $categoryName }} ({{ $categoryCount }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-text">
                        «Увесь склад» та «Категорія» формуються на сервері — це найнадійніший спосіб для великих переліків.
                        Архівні найменування з нульовим залишком
                        @if($withArchived)
                            показано. <a href="{{ route('warehouse-inventory.create') }}">Сховати їх</a>
                        @else
                            не включаються@if($hiddenArchivedCount > 0) (приховано: {{ $hiddenArchivedCount }})@endif; архівні із залишком перевіряються завжди.
                            @if($hiddenArchivedCount > 0)
                                <a href="{{ route('warehouse-inventory.create', ['with_archived' => 1]) }}">Показати архівні</a>
                            @endif
                        @endif
                    </div>
                </fieldset>

                <div id="manualSelection">
                <div class="row g-3 align-items-end mb-3">
                    <div class="col-md-6">
                        <label for="searchItems" class="form-label">Пошук позицій</label>
                        <input type="text" id="searchItems" class="form-control" placeholder="Назва, код або філія...">
                    </div>
                    <div class="col-md-6">
                        <div class="d-flex flex-wrap align-items-center gap-2">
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

                @if($inventoryItems->isEmpty())
                    <div class="text-center py-5">
                        <i class="bi bi-box-seam fs-1 text-muted"></i>
                        <h5 class="text-muted mt-3">Немає позицій для інвентаризації</h5>
                    </div>
                @else
                    <div class="list-group inventory-create-list">
                        @foreach($inventoryItems as $item)
                            <label class="list-group-item d-flex align-items-start gap-2 inventory-create-row"
                                   data-search="{{ mb_strtolower($item->equipment_type.' '.$item->inventory_number.' '.$item->brand.' '.$item->model.' '.$item->branch?->name.' '.$item->room_number) }}">
                                <input type="checkbox" class="form-check-input flex-shrink-0 mt-1 inventory-create-checkbox"
                                       name="items[]" value="{{ $item->id }}"
                                       @checked(in_array($item->id, $selectedItemIds, true))>
                                <span class="flex-grow-1 inventory-create-text">
                                    <strong class="d-block">{{ $item->equipment_type }}</strong>
                                    @if($item->inventory_number)
                                        <code class="d-block">{{ $item->inventory_number }}</code>
                                    @endif
                                    @if($item->brand || $item->model)
                                        <small class="text-muted d-block">{{ $item->brand }} {{ $item->model }}</small>
                                    @endif
                                    <span class="d-flex flex-wrap align-items-center gap-1 mt-1">
                                        <span class="badge {{ $item->isWarehouseItem() ? 'bg-warning' : 'bg-primary' }} text-wrap">
                                            {{ $item->branch?->name ?? 'Без філії' }}
                                        </span>
                                        @if($item->room_number)
                                            <small class="text-muted">каб. {{ $item->room_number }}</small>
                                        @endif
                                        @if($item->isArchived())
                                            <span class="badge bg-secondary">Архів</span>
                                        @endif
                                    </span>
                                </span>
                                <span class="flex-shrink-0 text-end">
                                    <span class="badge bg-info">{{ $item->quantity }}</span>
                                    @if($item->unit)
                                        <small class="text-muted d-block">{{ $item->unit }}</small>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <p class="text-muted text-center py-3 mb-0 d-none" id="noItemsFound">За цим запитом нічого не знайдено</p>
                @endif
                </div>

                <div class="d-flex flex-wrap justify-content-between gap-2 mt-4">
                    <a href="{{ route('warehouse-inventory.index') }}" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i> Скасувати
                    </a>
                    <button type="submit" class="btn btn-primary" id="submitInventory" disabled>
                        <i class="bi bi-clipboard-check"></i> Створити інвентаризацію
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
.inventory-create-list {
    max-height: 60vh;
    overflow-y: auto;
}
.inventory-create-text {
    min-width: 0;
    overflow-wrap: anywhere;
}
</style>
@endpush

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('inventoryCreateForm');
    const rows = Array.from(document.querySelectorAll('.inventory-create-row'));
    const checkboxes = Array.from(document.querySelectorAll('.inventory-create-checkbox'));
    const scopeRadios = Array.from(document.querySelectorAll('.inventory-scope'));
    const manualSelection = document.getElementById('manualSelection');
    const scopeCategory = document.getElementById('scopeCategory');
    const selectedCount = document.getElementById('selectedCount');
    const selectedCountField = document.getElementById('selectedCountField');
    const itemsJsonField = document.getElementById('itemsJsonField');
    const submitButton = document.getElementById('submitInventory');
    const searchInput = document.getElementById('searchItems');
    const noItemsFound = document.getElementById('noItemsFound');

    function currentScope() {
        const checked = scopeRadios.find(radio => radio.checked);
        return checked ? checked.value : 'selected';
    }

    function checkedIds() {
        return checkboxes.filter(checkbox => checkbox.checked).map(checkbox => Number(checkbox.value));
    }

    function refresh() {
        const scope = currentScope();
        const count = checkedIds().length;
        selectedCount.textContent = count;
        manualSelection.classList.toggle('d-none', scope !== 'selected');
        scopeCategory.disabled = scope !== 'category';
        submitButton.disabled = scope === 'selected' && count === 0;
    }

    function restoreInputs() {
        checkboxes.forEach(checkbox => { checkbox.disabled = false; });
        selectedCountField.disabled = true;
        itemsJsonField.disabled = true;
        refresh();
    }

    searchInput.addEventListener('input', function () {
        const term = this.value.trim().toLowerCase();
        let visibleRows = 0;

        rows.forEach(row => {
            const matches = term === '' || row.dataset.search.includes(term);
            row.classList.toggle('d-none', !matches);
            row.classList.toggle('d-flex', matches);
            if (matches) {
                visibleRows++;
            }
        });

        if (noItemsFound) {
            noItemsFound.classList.toggle('d-none', visibleRows > 0);
        }
    });

    document.getElementById('selectVisibleItems').addEventListener('click', function () {
        rows.filter(row => !row.classList.contains('d-none')).forEach(row => {
            row.querySelector('.inventory-create-checkbox').checked = true;
        });
        refresh();
    });

    document.getElementById('clearSelectedItems').addEventListener('click', function () {
        checkboxes.forEach(checkbox => {
            checkbox.checked = false;
        });
        refresh();
    });

    /* Вибір іде одним JSON-полем: тисячі окремих items[] сервер міг би мовчки обрізати (max_input_vars). */
    form.addEventListener('submit', function () {
        const manual = currentScope() === 'selected';
        const ids = checkedIds();

        selectedCountField.disabled = !manual;
        itemsJsonField.disabled = !manual;
        selectedCountField.value = ids.length;
        itemsJsonField.value = JSON.stringify(ids);
        checkboxes.forEach(checkbox => { checkbox.disabled = true; });
    });

    window.addEventListener('pageshow', restoreInputs);
    checkboxes.forEach(checkbox => checkbox.addEventListener('change', refresh));
    scopeRadios.forEach(radio => radio.addEventListener('change', refresh));

    refresh();
});
</script>
@endpush
