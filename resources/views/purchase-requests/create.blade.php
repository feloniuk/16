@extends('layouts.app')

@section('title', 'Створити заявку на закупівлю')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-11">
        <div class="stats-card p-4">
            <div class="mb-4">
                <h4>Створити заявку на закупівлю</h4>
                <p class="text-muted">Вкажіть необхідні товари та їх кількість</p>
            </div>

            @if($lowStockItems->count() > 0)
            <div class="alert alert-warning mb-4">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0"><i class="bi bi-exclamation-triangle"></i> Товари з низькими залишками: <small class="text-muted fw-normal">({{ $lowStockItems->count() }} поз.)</small></h6>
                    <small class="text-muted" id="lowStockPageInfo"></small>
                </div>
                <div class="row g-2" id="lowStockContainer">
                    @foreach($lowStockItems as $item)
                    <div class="col-md-6 col-lg-4 low-stock-item">
                        <button type="button" class="btn btn-sm btn-outline-warning w-100 text-start add-low-stock-btn"
                                data-name="{{ $item->equipment_type }}"
                                data-full-name="{{ $item->full_name ?? '' }}"
                                data-code="{{ $item->inventory_number }}"
                                data-qty="{{ $item->min_quantity - $item->total_quantity }}"
                                data-unit="{{ $item->unit }}"
                                data-price="{{ $item->price ?? 0 }}">
                            <strong>{{ $item->equipment_type }}</strong>
                            <br><small>Залишок: {{ $item->total_quantity }}/{{ $item->min_quantity }} | Недостає: {{ $item->min_quantity - $item->total_quantity }}</small>
                        </button>
                    </div>
                    @endforeach
                </div>
                <div class="d-flex justify-content-between align-items-center mt-2" id="lowStockPagination" style="display:none!important;">
                    <button type="button" class="btn btn-sm btn-outline-warning" id="lowStockPrev" disabled>
                        <i class="bi bi-chevron-left"></i> Назад
                    </button>
                    <span id="lowStockPageInfo2" class="small text-muted"></span>
                    <button type="button" class="btn btn-sm btn-outline-warning" id="lowStockNext">
                        Вперед <i class="bi bi-chevron-right"></i>
                    </button>
                </div>
            </div>
            @endif

            <form method="POST" action="{{ route('purchase-requests.store') }}" id="purchaseForm">
                @csrf

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="requested_date" class="form-label">Дата потреби <span class="text-danger">*</span></label>
                        <input type="date" name="requested_date" id="requested_date"
                               class="form-control @error('requested_date') is-invalid @enderror"
                               value="{{ old('requested_date') }}" required min="{{ date('Y-m-d') }}">
                        @error('requested_date')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-6">
                        <label for="description" class="form-label">Опис заявки</label>
                        <input type="text" name="description" id="description"
                               class="form-control @error('description') is-invalid @enderror"
                               value="{{ old('description') }}" placeholder="Короткий опис заявки">
                        @error('description')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    @include('purchase-requests._print-period-fields')
                </div>

                <!-- Товари -->
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5>Товари для закупівлі</h5>
                        <button type="button" class="btn btn-success btn-sm" onclick="addItemRow()">
                            <i class="bi bi-plus"></i> Додати товар
                        </button>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-stack stack-form" id="itemsTable">
                            <thead class="table-light">
                                <tr>
                                    <th width="28%">Назва товару *</th>
                                    <th width="10%">Код</th>
                                    <th width="8%">Кількість *</th>
                                    <th width="8%">Одиниця *</th>
                                    <th width="12%">Очікувана ціна</th>
                                    <th width="18%">Категорія</th>
                                    <th width="10%">Сума</th>
                                    <th width="6%"></th>
                                </tr>
                            </thead>
                            <tbody id="itemsTableBody">
                                <!-- Строки будут добавляться динамически -->
                            </tbody>
                            <tfoot>
                                <tr class="table-light">
                                    <th colspan="6" class="text-end">Загальна сума:</th>
                                    <th id="totalAmount">0.00 грн</th>
                                    <th></th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <div class="d-flex justify-content-end mt-3">
                        <button type="button" class="btn btn-success btn-sm" onclick="addItemRow()">
                            <i class="bi bi-plus"></i> Додати товар
                        </button>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="notes" class="form-label">Додаткові примітки</label>
                    <textarea name="notes" id="notes" class="form-control @error('notes') is-invalid @enderror"
                              rows="3" placeholder="Технічні вимоги, особливості постачання тощо">{{ old('notes') }}</textarea>
                    @error('notes')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="d-flex justify-content-between">
                    <a href="{{ route('purchase-requests.index') }}" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i> Скасувати
                    </a>
                    <div>
                        <button type="submit" name="action" value="save_draft" class="btn btn-outline-primary me-2">
                            <i class="bi bi-save"></i> Зберегти як чернетку
                        </button>
                        <button type="submit" name="action" value="submit" class="btn btn-primary">
                            <i class="bi bi-send"></i> Створити і подати
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal для вибору товару -->
<div class="modal fade" id="itemSelectModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Вибрати товар</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <input type="text" id="itemSearch" class="form-control" placeholder="Пошук товару...">
                </div>
                <div id="itemsList" style="max-height: 400px; overflow-y: auto;">
                    <!-- Items будут добавляться здесь -->
                </div>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
let itemCounter = 0;
let currentRow = null; // Зберігаємо посилання на поточний рядок

const warehouseItems = {!! json_encode($warehouseItems->map(function($item) {
    return [
        'equipment_type' => $item->equipment_type,
        'full_name' => $item->full_name,
        'inventory_number' => $item->inventory_number,
        'unit' => $item->unit,
        'price' => $item->price,
        'total_quantity' => $item->total_quantity,
        'min_quantity' => $item->min_quantity,
        'category' => $item->category
    ];
})) !!};

const availableCategories = {!! json_encode($categories ?? []) !!};

// Функція для екранування HTML спецсимволів
function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function addItemRow(itemData = null) {
    const tbody = document.getElementById('itemsTableBody');
    const row = document.createElement('tr');
    const rowId = 'row-' + itemCounter;
    row.setAttribute('data-row-id', rowId);

    // Створюємо HTML без даних (щоб уникнути проблем з екрануванням)
    row.innerHTML = `
        <td class="stack-full" data-label="Назва товару *">
            <div class="input-group input-group-sm">
                <input type="text" name="items[${itemCounter}][item_name]"
                       class="form-control form-control-sm item-name-input"
                       value="" placeholder="Назва товару" required>
                <button type="button" class="btn btn-outline-secondary item-select-btn" title="Вибрати зі складу">
                    <i class="bi bi-box-seam"></i>
                </button>
            </div>
        </td>
        <td data-label="Код">
            <input type="text" class="form-control form-control-sm item-code" value="" readonly>
            <input type="hidden" name="items[${itemCounter}][item_code]" class="item-code-hidden" value="">
        </td>
        <td class="stack-half" data-label="Кількість *">
            <input type="number" name="items[${itemCounter}][quantity]"
                   class="form-control form-control-sm quantity-input"
                   value="1" min="1" required
                   onchange="calculateRowTotal(this)">
        </td>
        <td class="stack-half" data-label="Одиниця *">
            <input type="text" name="items[${itemCounter}][unit]"
                   class="form-control form-control-sm unit-input"
                   value="шт" required>
        </td>
        <td class="stack-half" data-label="Очікувана ціна">
            <input type="number" name="items[${itemCounter}][estimated_price]"
                   class="form-control form-control-sm price-input"
                   value="" step="0.01" min="0" placeholder="0.00"
                   onchange="calculateRowTotal(this)">
        </td>
        <td class="stack-half" data-label="Категорія">
            <select name="items[${itemCounter}][category]" class="form-select form-select-sm category-select">
                <option value="">Без категорії</option>
                ${availableCategories.map(cat => `<option value="${escapeHtml(cat)}">${escapeHtml(cat)}</option>`).join('')}
            </select>
        </td>
        <td data-label="Сума">
            <span class="row-total fw-bold">0.00 грн</span>
        </td>
        <td class="stack-actions">
            <button type="button" class="btn btn-outline-danger btn-sm" onclick="removeItemRow(this)">
                <i class="bi bi-trash"></i><span class="d-md-none"> Видалити</span>
            </button>
        </td>
    `;

    // Додаємо обробник на кнопку вибору товару
    row.querySelector('.item-select-btn').addEventListener('click', function() {
        showItemSelect(row);
    });

    tbody.appendChild(row);

    // Якщо є дані - заповнюємо через DOM властивості (безпечно для спецсимволів)
    if (itemData) {
        const displayName = itemData.equipment_type || '';
        row.querySelector('.item-name-input').value = displayName;
        row.querySelector('.item-code').value = itemData.inventory_number || '';
        row.querySelector('.item-code-hidden').value = itemData.inventory_number || '';
        row.querySelector('.quantity-input').value = itemData.quantity || 1;
        row.querySelector('.unit-input').value = itemData.unit || 'шт';
        row.querySelector('.price-input').value = itemData.price || '';
        calculateRowTotal(row.querySelector('.price-input'));
    }

    itemCounter++;
    return row;
}

function showItemSelect(row) {
    currentRow = row; // Зберігаємо посилання на рядок
    renderItemsList();

    const modal = new bootstrap.Modal(document.getElementById('itemSelectModal'));
    modal.show();

    // Очищуємо пошук при відкритті
    document.getElementById('itemSearch').value = '';
}

function renderItemsList(searchValue = '') {
    const items = searchValue
        ? warehouseItems.filter(item =>
            item.equipment_type.toLowerCase().includes(searchValue.toLowerCase()) ||
            item.inventory_number.toLowerCase().includes(searchValue.toLowerCase())
          )
        : warehouseItems;

    const itemsList = document.getElementById('itemsList');

    if (items.length === 0) {
        itemsList.innerHTML = '<div class="text-center text-muted p-3">Товари не знайдені</div>';
        return;
    }

    itemsList.innerHTML = items.map((item, idx) => {
        const originalIndex = warehouseItems.indexOf(item);
        return `
        <div class="card mb-2">
            <div class="card-body p-2">
                <button type="button" class="btn btn-light w-100 text-start select-item-btn"
                        data-item-index="${originalIndex}">
                    <div class="d-flex justify-content-between">
                        <div>
                            <strong>${escapeHtml(item.equipment_type)}</strong>
                            ${item.full_name ? '<br><small class="text-success">✓ Повна назва</small>' : ''}
                            <br><small class="text-muted">Код: ${escapeHtml(item.inventory_number)}</small>
                        </div>
                        <div class="text-end">
                            <small>На складі: <span class="badge bg-info">${item.total_quantity}</span></small>
                            <br><small class="text-muted">Мін: ${item.min_quantity}</small>
                        </div>
                    </div>
                </button>
            </div>
        </div>
    `;
    }).join('');

    // Додаємо обробники для всіх кнопок
    document.querySelectorAll('.select-item-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const itemIndex = parseInt(this.dataset.itemIndex);
            const item = warehouseItems[itemIndex];
            selectItem(item);
        });
    });
}

function filterItems() {
    const searchValue = document.getElementById('itemSearch').value;
    renderItemsList(searchValue);
}

function selectItem(item) {
    if (!currentRow) return;

    // Використовуємо повну назву якщо є та не порожня, інакше коротку
    const displayName = (item.full_name && item.full_name.trim() !== '') ? item.full_name : item.equipment_type;

    currentRow.querySelector('.item-name-input').value = displayName;
    currentRow.querySelector('.item-code').value = item.inventory_number;
    currentRow.querySelector('.item-code-hidden').value = item.inventory_number;
    currentRow.querySelector('.unit-input').value = item.unit;
    currentRow.querySelector('.price-input').value = item.price || '';

    // Встановлюємо категорію якщо вона є
    const categorySelect = currentRow.querySelector('.category-select');
    if (categorySelect && item.category) {
        categorySelect.value = item.category;
    }

    calculateRowTotal(currentRow.querySelector('.price-input'));

    bootstrap.Modal.getInstance(document.getElementById('itemSelectModal')).hide();
    currentRow = null;
}

function removeItemRow(button) {
    if (document.querySelectorAll('#itemsTableBody tr').length > 1) {
        button.closest('tr').remove();
        calculateTotal();
    } else {
        alert('Має бути принаймні один товар у заявці');
    }
}

function calculateRowTotal(input) {
    const row = input.closest('tr');
    const quantity = parseFloat(row.querySelector('.quantity-input').value) || 0;
    const price = parseFloat(row.querySelector('.price-input').value) || 0;
    const total = quantity * price;

    row.querySelector('.row-total').textContent = total.toFixed(2) + ' грн';

    calculateTotal();
}

function calculateTotal() {
    let total = 0;
    document.querySelectorAll('.row-total').forEach(element => {
        const value = parseFloat(element.textContent.replace(' грн', '')) || 0;
        total += value;
    });

    document.getElementById('totalAmount').textContent = total.toFixed(2) + ' грн';
}

function addLowStockItem(name, fullName, code, suggestedQty, unit, price) {
    addItemRow({
        equipment_type: (fullName && fullName.trim() !== '') ? fullName : name,
        inventory_number: code,
        quantity: suggestedQty,
        unit: unit,
        price: price
    });
}

// Додаємо першу строку при завантаженні
document.addEventListener('DOMContentLoaded', function() {
    addItemRow();

    // Обробник для пошуку товарів
    const searchInput = document.getElementById('itemSearch');
    searchInput.addEventListener('input', filterItems);

    // Пагінація товарів з низькими залишками
    const lowStockItems = document.querySelectorAll('.low-stock-item');
    const perPage = 6;
    let currentPage = 0;
    const totalPages = Math.ceil(lowStockItems.length / perPage);
    const pagination = document.getElementById('lowStockPagination');
    const prevBtn = document.getElementById('lowStockPrev');
    const nextBtn = document.getElementById('lowStockNext');
    const pageInfo = document.getElementById('lowStockPageInfo');
    const pageInfo2 = document.getElementById('lowStockPageInfo2');

    function showPage(page) {
        lowStockItems.forEach((el, i) => {
            el.style.display = (i >= page * perPage && i < (page + 1) * perPage) ? '' : 'none';
        });
        const info = `Сторінка ${page + 1} з ${totalPages}`;
        if (pageInfo) { pageInfo.textContent = info; }
        if (pageInfo2) { pageInfo2.textContent = info; }
        if (prevBtn) { prevBtn.disabled = page === 0; }
        if (nextBtn) { nextBtn.disabled = page >= totalPages - 1; }
    }

    if (lowStockItems.length > perPage) {
        if (pagination) { pagination.style.setProperty('display', 'flex', 'important'); }
        showPage(0);
        prevBtn?.addEventListener('click', () => { if (currentPage > 0) { showPage(--currentPage); } });
        nextBtn?.addEventListener('click', () => { if (currentPage < totalPages - 1) { showPage(++currentPage); } });
    } else {
        showPage(0);
    }

    // Обробник для кнопок товарів з низькими залишками
    document.querySelectorAll('.add-low-stock-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const name = this.dataset.name;
            const fullName = this.dataset.fullName || '';
            const code = this.dataset.code;
            const qty = parseInt(this.dataset.qty);
            const unit = this.dataset.unit;
            const price = parseFloat(this.dataset.price);
            addLowStockItem(name, fullName, code, qty, unit, price);
        });
    });
});
</script>
@endpush

@push('styles')
<style>
.item-select-btn {
    white-space: normal;
    line-height: 1.5;
}
</style>
@endpush
