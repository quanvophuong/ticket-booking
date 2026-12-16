@props([
    'id',
    'label' => 'Date Range',
    'placeholder' => 'YYYY-MM-DD - YYYY-MM-DD',
    'name' => null,
])

<label class="small font-weight-bold text-muted mb-1" for="{{ $id }}">{{ $label }}</label>
<div class="input-group js-date-range-group">
    <input
        type="text"
        class="form-control bg-white js-date-range-input"
        id="{{ $id }}"
        @if (! blank($name)) name="{{ $name }}" @endif
        placeholder="{{ $placeholder }}"
        readonly
        style="cursor: pointer;"
        data-title="{{ $label }}"
    >
    <div class="input-group-append">
        <button type="button" class="btn btn-outline-secondary js-date-range-clear d-none" data-target="#{{ $id }}" title="Clear">
            <i class="la la-close"></i>
        </button>
        <button type="button" class="btn btn-outline-secondary js-date-range-open" data-target="#{{ $id }}" title="Select Date Range">
            <i class="la la-calendar"></i>
        </button>
    </div>
</div>
