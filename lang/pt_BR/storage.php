<?php

return [
    'title' => 'Armazenamento',
    'subtitle' => 'Espaço usado por documentos, anexos e PDFs da empresa, dentro da cota do plano.',
    'plan_is' => 'Plano :plan',
    'no_upload' => 'Este plano não tem envio de arquivos. Peça ao administrador da empresa para assinar um plano pago.',
    'usage' => ':used MB de :quota MB usados (:percent%)',
    'bar_label' => 'Uso do armazenamento da empresa',
    'alerts' => [
        'warning' => 'Quase cheio: a empresa já usou mais de 80% da cota. Exclua ou substitua arquivos antigos antes que ela acabe.',
        'critical' => 'Quase cheio: a empresa já usou mais de 95% da cota. Novos envios podem ser recusados em breve.',
        'full' => 'Cota esgotada: não é possível enviar novos arquivos até liberar espaço ou aumentar a cota.',
    ],
    'request' => [
        'button' => 'Solicitar mais cota',
        'admin_only' => 'Peça ao administrador da empresa para solicitar mais cota.',
        'note' => 'A contratação de cota extra é feita manualmente pela equipe do EHDA por enquanto. O pagamento online entra com o módulo de pagamentos.',
        'saved' => 'Pedido registrado. A equipe do EHDA vai entrar em contato para liberar mais cota.',
        'not_full' => 'O pedido de mais cota só está disponível quando a cota está esgotada.',
    ],
];
