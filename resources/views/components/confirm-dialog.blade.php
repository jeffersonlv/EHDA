{{-- Diálogo de confirmação de envio destrutivo: fica dentro do <form x-data="confirmSubmit">. --}}
<div x-show="asking" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-scrim/40 p-4" x-on:keydown.escape.window="cancel" x-on:click.self="cancel">
    <div role="alertdialog" aria-modal="true" aria-labelledby="confirm-dialog-title" aria-describedby="confirm-dialog-text" class="card w-full max-w-sm space-y-4 p-5 shadow-lg">
        <p id="confirm-dialog-text" class="text-sm text-ink" x-text="message"></p>
        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <button type="button" class="btn btn-secondary" x-on:click="cancel">{{ __('app.actions.cancel') }}</button>
            <button type="button" class="btn btn-danger" x-ref="accept" x-on:click="accept">{{ __('app.actions.confirm') }}</button>
        </div>
    </div>
</div>
