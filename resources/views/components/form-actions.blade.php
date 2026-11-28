{{-- Barra de ações do formulário: fixa no rodapé abaixo de 1024 px (acima da navegação inferior), alinhada à direita no desktop. --}}
<div {{ $attributes->merge(['class' => 'form-actions']) }}>
    {{ $slot }}
</div>
