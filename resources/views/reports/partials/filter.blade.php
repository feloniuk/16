{{-- Period and branch filter shared by the repairs and cartridges reports. Expects $routeName, $exportType, $branches, $dateFrom, $dateTo, $branchId. --}}
<form method="GET" action="{{ route($routeName) }}" class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="min-w-0">
            <label for="date_from" class="mb-1 block text-sm font-medium text-gray-700">Від</label>
            <input type="date" name="date_from" id="date_from" value="{{ $dateFrom->format('Y-m-d') }}"
                   class="w-full min-w-0 rounded-md border-gray-300 text-base shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm">
        </div>
        <div class="min-w-0">
            <label for="date_to" class="mb-1 block text-sm font-medium text-gray-700">До</label>
            <input type="date" name="date_to" id="date_to" value="{{ $dateTo->format('Y-m-d') }}"
                   class="w-full min-w-0 rounded-md border-gray-300 text-base shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm">
        </div>
        <div class="min-w-0">
            <label for="branch_id" class="mb-1 block text-sm font-medium text-gray-700">Філія</label>
            <select name="branch_id" id="branch_id" class="w-full min-w-0 rounded-md border-gray-300 text-base shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm">
                <option value="">Усі філії</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}" @selected($branchId === $branch->id)>{{ $branch->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex flex-wrap items-end gap-2">
            <button type="submit" class="inline-flex items-center gap-2 rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">
                <i class="bi bi-funnel"></i>
                Показати
            </button>
            <a href="{{ route('reports.export', ['type' => $exportType, 'date_from' => $dateFrom->format('Y-m-d'), 'date_to' => $dateTo->format('Y-m-d'), 'branch_id' => $branchId]) }}"
               class="inline-flex items-center gap-2 rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                <i class="bi bi-download"></i>
                CSV
            </a>
        </div>
    </div>
</form>
