@props([
    'formId',
    'resetId',
    'searchId' => null,
])

<form id="{{ $formId }}" class="mb-4" autocomplete="off">
    <div class="row align-items-end">
        {{ $slot }}
        <div class="col-md-auto mb-2 mb-md-0">
            <button type="submit" class="btn btn-brand mr-1" @if (! blank($searchId)) id="{{ $searchId }}" @endif>
                <i class="la la-search"></i> Search
            </button>
            <button type="button" class="btn btn-secondary" id="{{ $resetId }}">
                <i class="la la-refresh"></i> Reset
            </button>
        </div>
    </div>
</form>
