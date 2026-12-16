<?php
/**
 * Gera planilha CSV modelo compatível com Excel (UTF-8 BOM + delimitador ';').
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

requireAuth();
$companies = getAllCompanies();
$firstCompany = $companies[0]['name'] ?? 'Lumbrella Studio';
$secondCompany = $companies[1]['name'] ?? 'Solaris Café';

$nextMonth = (new DateTimeImmutable('first day of next month'))->format('Y-m');

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="modelo_planejamento_posts.csv"');

// BOM UTF-8 para o Excel reconhecer acentuação corretamente
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');
fputcsv($out, ['Titulo', 'Empresa', 'Tipo', 'Data', 'Hora', 'Campanha', 'Copy'], ';');

$examples = [
    [
        'Lançamento Campanha Lumbrella',
        $firstCompany,
        'Carrossel',
        $nextMonth . '-05',
        '18:00',
        'CAMPANHA LUMBRELLA',
        "Chegou a hora de revelar o que estamos preparando! ✨\n\nArraste para o lado e confira todos os detalhes.\n\n#CampanhaLumbrella #Novidade",
    ],
    [
        'Ideia de Post de Bastidores (Idealização)',
        $firstCompany,
        'Estático',
        $nextMonth . '-10',
        '11:30',
        'CAMPANHA LUMBRELLA',
        '',
    ],
    [
        'Dica Especial da Semana',
        $secondCompany,
        'Estático',
        $nextMonth . '-12',
        '09:00',
        'CAFÉ DA ESTAÇÃO',
        "Qual o seu método preferido para começar bem o dia? ☕️\n\nConta aqui nos comentários!",
    ],
];

foreach ($examples as $row) {
    fputcsv($out, $row, ';');
}
fclose($out);
exit;
