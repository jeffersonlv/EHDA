@if (session('status'))
    <div class="alert alert-ok mb-4" role="status" data-flash="ok">{{ session('status') }}</div>
@endif
@if (session('undo'))
    {{-- P2 (UX): aviso de exclusão com "Desfazer" por 8 s. A restauração vale por 60 s no servidor (TrashService). --}}
    <div class="alert alert-ok mb-4 flex flex-wrap items-center justify-between gap-3" role="status" data-flash="undo" x-data="undoToast">
        <span>{{ session('undo')['message'] }}</span>
        <form method="POST" action="{{ session('undo')['url'] }}">
            @csrf
            <button type="submit" class="btn btn-secondary min-h-touch">{{ __('app.trash.undo') }}</button>
        </form>
    </div>
@endif
@if (session('error'))
    <div class="alert alert-err mb-4" role="alert">{{ session('error') }}</div>
@endif
@if (session('warning'))
    <div class="alert alert-warn mb-4" role="status">{{ session('warning') }}</div>
@endif
