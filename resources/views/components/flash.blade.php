@if (session('status'))
    <div class="alert alert-ok mb-4" role="status" data-flash="ok">{{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-err mb-4" role="alert">{{ session('error') }}</div>
@endif
@if (session('warning'))
    <div class="alert alert-warn mb-4" role="status">{{ session('warning') }}</div>
@endif
