{{-- Reusable Keen Bootstrap 4 Modal Shell (@include('backoffice.partials.modal', ['modalId' => '...', 'title' => '...', 'size' => 'modal-lg'])) --}}
<div class="modal fade" id="{{ $modalId ?? 'k_backoffice_modal' }}" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog {{ $size ?? 'modal-lg' }} modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="{{ ($modalId ?? 'k_backoffice_modal') . '_title' }}">
                    {{ $title ?? 'Details' }}
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                {!! $slot ?? '' !!}
            </div>
            @if (! empty($footer))
                <div class="modal-footer">
                    {!! $footer !!}
                </div>
            @endif
        </div>
    </div>
</div>
