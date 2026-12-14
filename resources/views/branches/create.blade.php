@extends('layouts.app')

@section('title', 'Нова філія')

@section('content')
<div class="mx-auto max-w-xl rounded-lg border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
    <h2 class="mb-4 text-lg font-semibold text-gray-900">Нова філія</h2>

    <form method="POST" action="{{ route('branches.store') }}" class="flex flex-col gap-4">
        @csrf

        <div>
            <label for="name" class="mb-1 block text-sm font-medium text-gray-700">Назва філії</label>
            <input type="text" name="name" id="name" value="{{ old('name') }}" required maxlength="255"
                   class="w-full rounded-md border-gray-300 text-base shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm">
            @error('name')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex flex-wrap justify-end gap-2">
            <a href="{{ route('branches.index') }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Скасувати</a>
            <button type="submit" class="rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Створити</button>
        </div>
    </form>
</div>
@endsection
