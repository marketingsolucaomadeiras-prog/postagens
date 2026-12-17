<?php
/**
 * Exportação de Planilha CSV de Posts Registrados no Banco de Dados.
 *
 * Aceita filtros opcionais via GET (company_id, year, period, month, status,
 * approval, post_type, campaign, q) ou exporta todos os posts quando sem filtros.
 * Gera CSV em UTF-8 com BOM e delimitador ';' (compatível diretamente com Excel Brasil)
 * e com as mesmas colunas aceitas pelo importador para permitir reimportação.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

requireAuth();
$pdo = getDB();

$empresaId = isset($_GET['company_id']) && $_GET['company_id'] !== '' ? (int) $_GET['company_id'] : 0;
$ano = isset($_GET['year']) && $_GET['year'] !== '' ? (int) $_GET['year'] : 0;
$periodo = trim((string) ($_GET['period'] ?? ''));
$mesInformado = isset($_GET['month']) && $_GET['month'] !== '' ? (int) $_GET['month'] : 0;
$mes = ($mesInformado >= 1 && $mesInformado <= 12) ? $mesInformado : 0;
$status = trim((string) ($_GET['status'] ?? ''));
$aprovacao = trim((string) ($_GET['approval'] ?? ''));
$tipoPost = trim((string) ($_GET['post_type'] ?? ''));
$campanha = trim((string) ($_GET['campaign'] ?? ''));
$busca = trim((string) ($_GET['q'] ?? ''));

$where = [];
$params = [];

if ($empresaId > 0) {
    $where[] = 'p.company_id = :cid';
    $params['cid'] = $empresaId;
}

// Aplica filtro de período ou mês específico se informado
$hoje = new DateTimeImmutable('today');
if ($periodo === 'week') {
    $dw = (int) $hoje->format('w');
    $ini = $hoje->modify("-{$dw} days");
    $fim = $ini->modify('+6 days');
    $where[] = '(p.scheduled_at >= :dt_ini AND p.scheduled_at <= :dt_fim)';
    $params['dt_ini'] = $ini->format('Y-m-d') . ' 00:00:00';
    $params['dt_fim'] = $fim->format('Y-m-d') . ' 23:59:59';
} elseif ($periodo === 'next7') {
    $fim = $hoje->modify('+7 days');
    $where[] = '(p.scheduled_at >= :dt_ini AND p.scheduled_at <= :dt_fim)';
    $params['dt_ini'] = $hoje->format('Y-m-d') . ' 00:00:00';
    $params['dt_fim'] = $fim->format('Y-m-d') . ' 23:59:59';
} elseif ($periodo === 'month') {
    $y = (int) $hoje->format('Y');
    $m = (int) $hoje->format('n');
    $ult = (int) $hoje->format('t');
    $where[] = '(p.scheduled_at >= :dt_ini AND p.scheduled_at <= :dt_fim)';
    $params['dt_ini'] = sprintf('%04d-%02d-01 00:00:00', $y, $m);
    $params['dt_fim'] = sprintf('%04d-%02d-%02d 23:59:59', $y, $m, $ult);
} elseif (($periodo === 'custom_month' || $periodo === '') && $mes >= 1 && $mes <= 12) {
    $anoFiltro = $ano > 0 ? $ano : (int) date('Y');
    $ref = new DateTimeImmutable(sprintf('%04d-%02d-01', $anoFiltro, $mes));
    $ult = (int) $ref->format('t');
    $where[] = '(p.scheduled_at >= :dt_ini AND p.scheduled_at <= :dt_fim)';
    $params['dt_ini'] = sprintf('%04d-%02d-01 00:00:00', $anoFiltro, $mes);
    $params['dt_fim'] = sprintf('%04d-%02d-%02d 23:59:59', $anoFiltro, $mes, $ult);
} elseif ($periodo === 'unscheduled') {
    $where[] = 'p.scheduled_at IS NULL';
} elseif ($ano > 0 && ($periodo === 'year' || !empty($_GET['filter_year']))) {
    $where[] = '(p.scheduled_at LIKE :ano_like OR p.scheduled_at IS NULL)';
    $params['ano_like'] = sprintf('%04d-%%', $ano);
}

if ($status !== '' && $status !== 'all') {
    $where[] = 'p.status = :status';
    $params['status'] = $status;
}

if (in_array($tipoPost, ['estatico', 'carrossel'], true)) {
    $where[] = 'p.post_type = :post_type';
    $params['post_type'] = $tipoPost;
}

if ($aprovacao === 'pendente') {
    $where[] = "(p.copy_status = 'pendente' OR p.image_status = 'pendente')";
} elseif ($aprovacao === 'copy_pendente') {
    $where[] = "p.copy_status = 'pendente'";
} elseif ($aprovacao === 'imagem_pendente') {
    $where[] = "p.image_status = 'pendente'";
} elseif ($aprovacao === 'ajustes') {
    $where[] = "(p.copy_status = 'alteracao_solicitada' OR p.image_status = 'alteracao_solicitada')";
} elseif ($aprovacao === 'tudo_aprovado') {
    $where[] = "(p.copy_status = 'aprovado' AND p.image_status = 'aprovado')";
}

if ($campanha !== '') {
    $where[] = 'LOWER(p.campaign) LIKE :campaign';
    $params['campaign'] = '%' . mb_strtolower($campanha, 'UTF-8') . '%';
}

if ($busca !== '') {
    $where[] = '(LOWER(p.title) LIKE :busca OR LOWER(p.copy) LIKE :busca OR LOWER(p.campaign) LIKE :busca)';
    $params['busca'] = '%' . mb_strtolower($busca, 'UTF-8') . '%';
}

$sql = '
    SELECT p.*, c.name AS company_name
    FROM posts p
    JOIN companies c ON c.id = p.company_id
';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY CASE WHEN p.scheduled_at IS NULL THEN 1 ELSE 0 END, p.scheduled_at ASC, p.id ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$posts = $stmt->fetchAll();

// Define nome amigável para o arquivo exportado (incluindo mês/ano quando filtrados)
$sufixo = 'todos';
if ($empresaId > 0) {
    $emp = getCompanyById($empresaId);
    if ($emp) {
        $sufixo = slugify($emp['name']);
    }
}
if ($mes >= 1 && $mes <= 12) {
    $anoNome = $ano > 0 ? $ano : (int) date('Y');
    $sufixo .= sprintf('_%04d_%02d', $anoNome, $mes);
} elseif ($ano > 0 && ($periodo === 'year' || !empty($_GET['filter_year']))) {
    $sufixo .= '_' . $ano;
}
$nomeArquivo = sprintf('planner_posts_%s_%s.csv', $sufixo, date('Ymd_His'));

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nomeArquivo . '"');
header('Pragma: no-cache');
header('Expires: 0');

// BOM UTF-8 para abrir com acentuação perfeita no Excel
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');
$mesesPt = monthNamesPt();

fputcsv($out, [
    'ID',
    'Titulo',
    'Empresa',
    'Tipo',
    'Mes',
    'Data',
    'Hora',
    'Campanha',
    'Status',
    'Aprovacao_Copy',
    'Aprovacao_Arte',
    'Redes_Programadas',
    'Copy',
], ';');

foreach ($posts as $p) {
    $dataCol = '';
    $horaCol = '';
    $mesCol = 'Sem data';
    if (!empty($p['scheduled_at'])) {
        $partes = preg_split('/[ T]/', (string) $p['scheduled_at']);
        $dataCol = $partes[0] ?? '';
        $horaCol = isset($partes[1]) ? substr($partes[1], 0, 5) : '';
        $pedacosData = explode('-', $dataCol);
        if (count($pedacosData) === 3) {
            $numMes = (int) $pedacosData[1];
            $mesCol = ($mesesPt[$numMes] ?? sprintf('%02d', $numMes)) . '/' . $pedacosData[0];
        }
    }

    $redesLista = [];
    if (!empty($p['publish_targets'])) {
        $dec = json_decode((string) $p['publish_targets'], true);
        if (is_array($dec)) {
            foreach (['instagram' => 'Instagram', 'facebook' => 'Facebook', 'linkedin' => 'LinkedIn'] as $rk => $rLabel) {
                if (!empty($dec[$rk]['enabled'])) {
                    $redesLista[] = $rLabel;
                }
            }
        }
    }

    fputcsv($out, [
        (int) $p['id'],
        (string) $p['title'],
        (string) $p['company_name'],
        $p['post_type'] === 'carrossel' ? 'Carrossel' : 'Estático',
        $mesCol,
        $dataCol,
        $horaCol,
        (string) ($p['campaign'] ?? ''),
        statusMeta((string) $p['status'])['label'],
        approvalStatusMeta((string) $p['copy_status'])['label'],
        approvalStatusMeta((string) $p['image_status'])['label'],
        implode(', ', $redesLista),
        (string) ($p['copy'] ?? ''),
    ], ';');
}

fclose($out);
exit;
