<?php

/*
| Texto genérico, a revisar antes da produção (ADR-0026). Mudou o texto: mude a versão em config/legal.php.
*/

return [
    'title' => 'Política de Privacidade',
    'sections' => [
        [
            'title' => 'Sobre esta política',
            'paragraphs' => ['Esta política explica quais dados pessoais o EHDA trata, para que eles servem e quais são os seus direitos, conforme a Lei Geral de Proteção de Dados (LGPD, Lei nº 13.709/2018).'],
        ],
        [
            'title' => 'Quem decide sobre os dados',
            'items' => [
                'Dados cadastrados pela empresa, como contatos de fornecedores e documentos: a empresa decide como usá-los (controladora) e o EHDA os trata em nome dela (operador).',
                'Dados da conta, da contratação e da segurança do sistema: o EHDA decide como usá-los (controlador).',
            ],
        ],
        [
            'title' => 'Dados que tratamos',
            'items' => [
                'Conta: nome, e-mail, telefone (opcional), perfil de acesso e senha, guardada de forma que não pode ser lida.',
                'Empresa: razão social, CNPJ, telefone, plano e pagamentos.',
                'Conteúdo cadastrado: fornecedores, contatos, órgãos públicos, editais, orçamentos, preços, documentos e notas.',
                'Uso e segurança: endereço IP, navegador, páginas acessadas, data e hora, entradas no sistema e ações realizadas.',
                'Atendimento: o que você escreve ao pedir ajuda, a página em que estava e o navegador usado.',
                'Aceite dos termos: usuário, versão, data, hora e endereço IP.',
                'Avisos no navegador, se você ativar: o endereço de entrega gerado pelo navegador.',
            ],
        ],
        [
            'title' => 'Para que usamos',
            'items' => [
                'prestar o serviço contratado e dar suporte;',
                'controlar o acesso e proteger o sistema contra fraudes, falhas e ataques;',
                'enviar e-mails e avisos sobre a conta, prazos e editais;',
                'cobrar pelo plano e cumprir obrigações legais;',
                'corrigir erros e melhorar o sistema.',
            ],
            'closing' => 'Tratamos esses dados para executar o contrato, cumprir a lei e atender a interesses legítimos, como a segurança. Não vendemos dados pessoais e não os usamos para publicidade.',
        ],
        [
            'title' => 'Com quem compartilhamos',
            'items' => [
                'Empresas que fornecem a hospedagem e o envio de e-mails do sistema.',
                'Serviço de avisos do seu navegador, se você ativar os avisos.',
                'Ferramenta de inteligência artificial, somente se a empresa a conectar.',
                'Autoridades, quando a lei ou uma ordem judicial exigir.',
            ],
            'closing' => 'Alguns desses fornecedores podem guardar ou processar dados fora do Brasil. Nesses casos, seguimos as regras da LGPD para transferência internacional.',
        ],
        [
            'title' => 'Cookies',
            'paragraphs' => ['Usamos apenas cookies necessários para manter você conectado e proteger os formulários. O navegador também guarda a sua preferência de tema. Não usamos cookies de publicidade nem de análise de comportamento.'],
        ],
        [
            'title' => 'Por quanto tempo guardamos',
            'paragraphs' => ['Guardamos os dados enquanto a conta da empresa existir e pelo tempo necessário para cumprir a lei ou defender direitos. Registros técnicos são apagados, ou têm o endereço IP removido, depois de um prazo limitado. O registro do aceite é mantido como prova enquanto for necessário.'],
        ],
        [
            'title' => 'Segurança',
            'paragraphs' => ['Separamos os dados de cada empresa, controlamos o acesso por perfil e registramos ações importantes. Nenhum sistema é totalmente imune a falhas. Se houver um incidente com risco relevante para você, avisaremos os envolvidos e a Autoridade Nacional de Proteção de Dados (ANPD), como a lei determina.'],
        ],
        [
            'title' => 'Seus direitos',
            'paragraphs' => ['Você pode pedir:'],
            'items' => [
                'confirmação de que tratamos seus dados e acesso a eles;',
                'correção de dados incompletos ou errados;',
                'anonimização, bloqueio ou exclusão, nos casos previstos em lei;',
                'portabilidade e informação sobre compartilhamento;',
                'oposição a um tratamento irregular ou revogação de um consentimento.',
            ],
            'closing' => 'Se os dados foram cadastrados pela empresa em que você trabalha ou com a qual negocia, faça o pedido primeiro a ela. Você também pode reclamar à ANPD.',
        ],
        [
            'title' => 'Mudanças e contato',
            'paragraphs' => [
                'Se esta política mudar, o sistema mostrará a nova versão.',
                'Dúvidas e pedidos sobre dados pessoais podem ser enviados pelos canais de atendimento do EHDA.',
            ],
        ],
    ],
];
