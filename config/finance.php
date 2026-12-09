<?php

/*
| Financeiro da plataforma (A06). Preços em centavos, por ciclo, conforme o A04 (valor já com desconto).
| Só o admin da plataforma enxerga; nenhum número daqui aparece para as empresas.
*/
return [

    // R$ em centavos: plano => ciclo => valor do ciclo inteiro.
    'prices' => [
        'silver' => ['monthly' => 4900, 'quarterly' => 14000, 'semiannual' => 26500, 'annual' => 49000],
        'gold' => ['monthly' => 7900, 'quarterly' => 22500, 'semiannual' => 42700, 'annual' => 79000],
        'diamond' => ['monthly' => 9900, 'quarterly' => 28200, 'semiannual' => 53500, 'annual' => 99000],
        'ia' => ['monthly' => 15900, 'quarterly' => 45300, 'semiannual' => 85900, 'annual' => 159000],
    ],

    // Dias de atraso antes da suspensão (A04a, RA32); usado para registrar eventos de atraso e suspensão.
    'grace_days' => 10,

    // A06b: premissas padrão da projeção (basis points de churn mensal, novas assinaturas por mês).
    'projection' => [
        'default_churn_bp' => 200,
        'default_new_per_month' => 2,
        'months' => 12,
    ],

    // RF15: alertas ficam só em log até o Jef ligar o e-mail.
    'alerts_mail' => (bool) env('FINANCE_ALERTS_MAIL', false),
    'alert_churn_bp' => 500,
    'alert_past_due_days' => 5,
];
