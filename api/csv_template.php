<?php
/**
 * Gera modelos prontos de planilha CSV:
 * - ?tipo=anual  (padrão): modelo de Planejamento Anual (12 meses) compatível com Excel Brasil (';')
 * - ?tipo=mensal         : modelo de Planejamento Mensal (';')
 * - ?tipo=sheets         : modelo anual pronto para importar no Google Sheets (',')
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

requireAuth();
$companies = getAllCompanies();
$emp1 = $companies[0]['name'] ?? 'Lumbrella Studio';
$emp2 = $companies[1]['name'] ?? 'Solaris Café';
$emp3 = $companies[2]['name'] ?? 'Vértice Tech';
$emp4 = $companies[3]['name'] ?? 'Aura Wellness';

$tipo = trim((string) ($_GET['tipo'] ?? 'anual'));
$ano = (int) date('Y');
$proxMes = (new DateTimeImmutable('first day of next month'))->format('Y-m');

$delimitador = ($tipo === 'sheets') ? ',' : ';';
$nomeArquivo = match ($tipo) {
    'mensal' => "modelo_planejamento_mensal_{$proxMes}.csv",
    'sheets' => "modelo_google_sheets_anual_{$ano}.csv",
    default => "modelo_planejamento_anual_{$ano}.csv",
};

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nomeArquivo . '"');
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');
fputcsv($out, ['Codigo', 'Titulo', 'Empresa', 'Tipo', 'Data', 'Hora', 'Campanha', 'Status', 'Copy'], $delimitador);

if ($tipo === 'mensal') {
    $linhas = [
        ['MES-01', 'Lançamento da Campanha do Mês', $emp1, 'Carrossel', $proxMes . '-05', '18:00', 'CAMPANHA LUMBRELLA', 'Em Aprovação', "Chegou a hora de revelar o que estamos preparando!\n\nArraste para o lado e confira.\n\n#CampanhaLumbrella"],
        ['MES-02', 'Bastidores de Produção (Idealização)', $emp1, 'Estático', $proxMes . '-10', '11:30', 'CAMPANHA LUMBRELLA', 'Idealização', ''],
        ['MES-03', 'Dica Prática da Semana', $emp2, 'Estático', $proxMes . '-15', '09:00', 'CAFÉ DA ESTAÇÃO', 'A Agendar', "Qual o seu ritual favorito para começar bem o dia?\n\nConta nos comentários!"],
    ];
} else {
    // Planejamento Anual completo (exemplos distribuídos de Janeiro a Dezembro)
    $linhas = [
        ['PLN-01', 'Metas e Novidades do Ano', $emp1, 'Carrossel', "{$ano}-01-12", '18:00', 'PLANEJAMENTO ANUAL', 'Agendado', "Começamos {$ano} com projetos inéditos.\n\nDeslize e veja o que vem por aí!"],
        ['PLN-02', 'Bastidores de Verão', $emp2, 'Estático', "{$ano}-02-10", '09:30', 'VERÃO SOLARIS', 'A Agendar', "Receita gelada especial para os dias quentes."],
        ['PLN-03', 'Guia Prático de Produtividade', $emp3, 'Carrossel', "{$ano}-03-14", '17:00', 'CRESCIMENTO B2B', 'Em Aprovação', "5 processos simples para sua equipe ganhar tempo toda semana."],
        ['PLN-04', 'Rotina de Equilíbrio no Outono', $emp4, 'Estático', "{$ano}-04-08", '08:30', 'BEM-ESTAR', 'Idealização', ''],
        ['PLN-05', 'Dia das Mães — Homenagem Especial', $emp1, 'Carrossel', "{$ano}-05-09", '11:00', 'CAMPANHA LUMBRELLA', 'Idealização', ''],
        ['PLN-06', 'Tendências do Semestre', $emp3, 'Carrossel', "{$ano}-06-18", '18:00', 'INOVAÇÃO', 'Idealização', ''],
        ['PLN-07', 'Edição Especial de Inverno', $emp2, 'Estático', "{$ano}-07-11", '10:00', 'CAFÉ DE INVERNO', 'Idealização', ''],
        ['PLN-08', 'Dia dos Pais — Seleção Especial', $emp1, 'Estático', "{$ano}-08-07", '12:00', 'CAMPANHA LUMBRELLA', 'Idealização', ''],
        ['PLN-09', 'Setembro Amarelo e Saúde Mental', $emp4, 'Carrossel', "{$ano}-09-10", '09:00', 'CUIDADO REAL', 'Idealização', ''],
        ['PLN-10', 'Pré-lançamento Q4', $emp3, 'Estático', "{$ano}-10-15", '17:30', 'ESCALA Q4', 'Idealização', ''],
        ['PLN-11', 'Esquenta Black Friday', $emp1, 'Carrossel', "{$ano}-11-20", '18:00', 'BLACK FRIDAY', 'Idealização', ''],
        ['PLN-12', 'Retrospectiva e Boas Festas', $emp2, 'Estático', "{$ano}-12-22", '11:00', 'FIM DE ANO', 'Idealização', ''],
    ];
}

foreach ($linhas as $row) {
    fputcsv($out, $row, $delimitador);
}
fclose($out);
exit;
