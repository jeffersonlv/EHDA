<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Termos de Uso e Política de Privacidade (ADR-0026)
    |--------------------------------------------------------------------------
    |
    | version: vale para os dois textos (lang/pt_BR/legal_terms.php e legal_privacy.php). Mudou o texto, mude a
    | versão e a data: todos os usuários de empresa precisam aceitar de novo.
    | enforced: exige o aceite para usar o sistema (desligado nos testes em phpunit.xml).
    |
    */

    'version' => '1.0',
    'effective_date' => '2027-01-02',
    'enforced' => (bool) env('EHDA_LEGAL_ENFORCED', true),

];
