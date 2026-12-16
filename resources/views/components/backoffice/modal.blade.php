@props([
    'id',
    'title' => 'Modal',
    'size' => 'modal-lg',
    'formId' => null,
    'submitId' => null,
    'submitLabel' => 'Save',
])

<div class="modal fade" id="{{ $id }}" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog {{ $size }} modal-dialog-centered" role="document">
        <div class="modal-content">
            @if (! blank($formId))
                <form id="{{ $formId }}" autocomplete="off">
            @endif
                    <div class="modal-header">
                        <h5 class="modal-title" id="{{ $id }}-title">{{ $title }}</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        {{ $slot }}
                    </div>
                    <div class="modal-footer">
                        @if (isset($footer))
                            {{ $footer }}
                        @else
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                            @if (! blank($formId))
                                <button type="submit" class="btn btn-brand" @if (! blank($submitId)) id="{{ $submitId }}" @endif>
                                    {{ $submitLabel }}
                                </button>
                            @endif
                        @endif
                    </div>
            @if (! blank($formId))
                </form>
            @endif
        </div>
    </div>
</div>
