<?php
/**
 * Importador de Planilha CSV (Preview + Gravação) para criação em lote de posts do mês.
 * Aceita delimitadores ';' ou ',', UTF-8 (com ou sem BOM) e Windows-1252/ISO-8859-1.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = requireAuth(true);
if (!canCreatePosts($user)) {
    jsonResponse(['ok' => false, 'error' => 'Apenas o perfil Social Media pode importar planilhas CSV.'], 403);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$csrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!verifyCsrf($csrf)) {
    jsonResponse(['ok' => false, 'error' => 'Token CSRF inválido.'], 403);
}

$mode = trim((string) ($_POST['mode'] ?? 'preview')); // 'preview' ou 'commit'
$defaultCompanyId = (int) ($_POST['default_company_id'] ?? 0);
$defaultMonth = trim((string) ($_POST['default_month'] ?? '')); // Opcional YYYY-MM

$pdo = getDB();
$companies = getAllCompanies();
$companyMapById = [];
$companyMapByName = [];
foreach ($companies as $c) {
    $companyMapById[(int) $c['id']] = $c;
    $companyMapByName[normalizeHeader($c['name'])] = $c;
    $companyMapByName[normalizeHeader($c['slug'])] = $c;
    $companyMapByName[normalizeHeader(ltrim($c['instagram_handle'], '@'))] = $c;
}

if ($mode === 'commit' && !empty($_POST['rows_json'])) {
    $rows = json_decode((string) $_POST['rows_json'], true);
    if (!is_array($rows) || empty($rows)) {
        jsonResponse(['ok' => false, 'error' => 'Nenhuma linha válida para importar.'], 400);
    }

    $created = 0;
    $skipped = 0;

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            INSERT INTO posts (
                company_id, title, copy, post_type, scheduled_at, campaign,
                status, copy_status, image_status, created_by, updated_by
            ) VALUES (
                :company_id, :title, :copy, :post_type, :scheduled_at, :campaign,
                :status, :copy_status, :image_status, :created_by, :updated_by
            )
        ');

        foreach ($rows as $row) {
            if (!empty($row['error'])) {
                $skipped++;
                continue;
            }
            $cid = (int) ($row['company_id'] ?? 0);
            $title = trim((string) ($row['title'] ?? ''));
            if ($cid <= 0 || !isset($companyMapById[$cid]) || $title === '') {
                $skipped++;
                continue;
            }
            $copy = str_replace(["\r\n", "\r"], "\n", (string) ($row['copy'] ?? ''));
            $postType = ($row['post_type'] ?? 'estatico') === 'carrossel' ? 'carrossel' : 'estatico';
            $scheduledAt = !empty($row['scheduled_at']) ? (string) $row['scheduled_at'] : null;
            $campaign = trim((string) ($row['campaign'] ?? ''));
            $status = in_array($row['status'] ?? '', ['idealizacao', 'aguardando_aprovacao'], true)
                ? $row['status']
                : (trim($copy) === '' ? 'idealizacao' : 'aguardando_aprovacao');

            $stmt->execute([
                'company_id' => $cid,
                'title' => $title,
                'copy' => $copy,
                'post_type' => $postType,
                'scheduled_at' => $scheduledAt,
                'campaign' => $campaign,
                'status' => $status,
                'copy_status' => 'pendente',
                'image_status' => 'pendente',
                'created_by' => $user['id'],
                'updated_by' => $user['id'],
            ]);
            $created++;
        }

        $pdo->commit();
        jsonResponse([
            'ok' => true,
            'created' => $created,
            'skipped' => $skipped,
            'message' => "{$created} postagem(ns) importada(s) com sucesso!",
        ]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        jsonResponse(['ok' => false, 'error' => 'Erro ao gravar posts: ' . $e->getMessage()], 500);
    }
}

// Modo preview (ou upload direto): lê o arquivo CSV enviado
if (empty($_FILES['csv_file']) || ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    jsonResponse(['ok' => false, 'error' => 'Selecione um arquivo CSV válido para importar.'], 400);
}

$rawContent = file_get_contents($_FILES['csv_file']['tmp_name']);
if ($rawContent === false || trim($rawContent) === '') {
    jsonResponse(['ok' => false, 'error' => 'O arquivo CSV está vazio.'], 400);
}

// Remove BOM UTF-8
$rawContent = preg_replace('/^\xEF\xBB\xBF/', '', $rawContent);

// Converte encoding caso salvo no Excel em Windows-1252 / ISO-8859-1
if (!mb_check_encoding($rawContent, 'UTF-8')) {
    $rawContent = mb_convert_encoding($rawContent, 'UTF-8', 'Windows-1252, ISO-8859-1');
}

// Auto-detecta delimitador na primeira linha (';' ou ',')
$firstLineEnd = strpos($rawContent, "\n");
$firstLine = $firstLineEnd !== false ? substr($rawContent, 0, $firstLineEnd) : $rawContent;
$semicolons = substr_count($firstLine, ';');
$commas = substr_count($firstLine, ',');
$delimiter = $semicolons >= $commas ? ';' : ',';

$tmp = fopen('php://temp', 'r+');
fwrite($tmp, $rawContent);
rewind($tmp);

$headers = fgetcsv($tmp, 0, $delimiter);
if (!$headers || count($headers) < 1) {
    fclose($tmp);
    jsonResponse(['ok' => false, 'error' => 'Não foi possível ler o cabeçalho do CSV.'], 400);
}

$colMap = mapCsvColumns($headers);
if ($colMap['title'] === null) {
    fclose($tmp);
    jsonResponse([
        'ok' => false,
        'error' => 'Coluna "Titulo" (ou "Tema") não encontrada no cabeçalho do CSV. Baixe a planilha modelo para conferir.',
    ], 400);
}

$parsedRows = [];
$lineNumber = 1;

while (($cells = fgetcsv($tmp, 0, $delimiter)) !== false) {
    $lineNumber++;
    // Ignora linhas totalmente em branco
    $joined = trim(implode('', $cells));
    if ($joined === '') {
        continue;
    }

    $title = trim((string) getCell($cells, $colMap['title']));
    $copy = str_replace(["\r\n", "\r"], "\n", (string) getCell($cells, $colMap['copy']));
    $campaign = trim((string) getCell($cells, $colMap['campaign']));
    $rawCompany = trim((string) getCell($cells, $colMap['company']));
    $rawType = trim((string) getCell($cells, $colMap['type']));
    $rawDate = trim((string) getCell($cells, $colMap['date']));
    $rawTime = trim((string) getCell($cells, $colMap['time']));
    $rawDateTime = trim((string) getCell($cells, $colMap['datetime']));

    // Resolve empresa
    $resolvedCompany = null;
    if ($rawCompany !== '') {
        $normComp = normalizeHeader($rawCompany);
        if (isset($companyMapByName[$normComp])) {
            $resolvedCompany = $companyMapByName[$normComp];
        } elseif (ctype_digit($rawCompany) && isset($companyMapById[(int) $rawCompany])) {
            $resolvedCompany = $companyMapById[(int) $rawCompany];
        } else {
            // Busca parcial
            foreach ($companies as $c) {
                if (strpos(normalizeHeader($c['name']), $normComp) !== false || strpos($normComp, normalizeHeader($c['name'])) !== false) {
                    $resolvedCompany = $c;
                    break;
                }
            }
        }
    }
    if (!$resolvedCompany && $defaultCompanyId > 0 && isset($companyMapById[$defaultCompanyId])) {
        $resolvedCompany = $companyMapById[$defaultCompanyId];
    }

    // Resolve tipo (Estático ou Carrossel)
    $normType = normalizeHeader($rawType);
    $postType = (strpos($normType, 'carrossel') !== false || strpos($normType, 'carousel') !== false)
        ? 'carrossel'
        : 'estatico';

    // Resolve data e hora
    $scheduledAt = parseFlexibleDateTime($rawDateTime, $rawDate, $rawTime, $defaultMonth);

    // Status inicial: se não tem copy, entra em Idealização!
    $status = trim($copy) === '' ? 'idealizacao' : 'aguardando_aprovacao';

    $error = null;
    if ($title === '') {
        $error = 'Título/Tema em branco.';
    } elseif (!$resolvedCompany) {
        $error = 'Empresa não reconhecida ("' . $rawCompany . '"). Selecione uma empresa padrão ou ajuste o nome no CSV.';
    }

    $parsedRows[] = [
        'line' => $lineNumber,
        'title' => $title,
        'company_id' => $resolvedCompany ? (int) $resolvedCompany['id'] : 0,
        'company_name' => $resolvedCompany ? $resolvedCompany['name'] : ($rawCompany ?: 'Não definida'),
        'post_type' => $postType,
        'scheduled_at' => $scheduledAt,
        'campaign' => $campaign,
        'copy' => $copy,
        'status' => $status,
        'error' => $error,
    ];
}
fclose($tmp);

$validCount = count(array_filter($parsedRows, fn($r) => empty($r['error'])));
$errorCount = count($parsedRows) - $validCount;

jsonResponse([
    'ok' => true,
    'delimiter' => $delimiter,
    'total' => count($parsedRows),
    'valid' => $validCount,
    'errors' => $errorCount,
    'rows' => $parsedRows,
]);

function normalizeHeader(string $str): string
{
    $str = mb_strtolower(trim($str), 'UTF-8');
    $map = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n',
    ];
    $str = strtr($str, $map);
    return preg_replace('/[^a-z0-9]+/', '', $str) ?? '';
}

function mapCsvColumns(array $headers): array
{
    $map = [
        'title' => null,
        'company' => null,
        'type' => null,
        'date' => null,
        'time' => null,
        'datetime' => null,
        'campaign' => null,
        'copy' => null,
    ];

    foreach ($headers as $idx => $h) {
        $n = normalizeHeader((string) $h);
        if ($map['title'] === null && (strpos($n, 'titulo') !== false || strpos($n, 'tema') !== false || $n === 'post')) {
            $map['title'] = $idx;
        } elseif ($map['company'] === null && (strpos($n, 'empresa') !== false || strpos($n, 'cliente') !== false || strpos($n, 'marca') !== false)) {
            $map['company'] = $idx;
        } elseif ($map['type'] === null && (strpos($n, 'tipo') !== false || strpos($n, 'formato') !== false)) {
            $map['type'] = $idx;
        } elseif ($map['datetime'] === null && (strpos($n, 'datahora') !== false || strpos($n, 'dataehora') !== false || strpos($n, 'agendamento') !== false)) {
            $map['datetime'] = $idx;
        } elseif ($map['date'] === null && (strpos($n, 'data') !== false || $n === 'dia')) {
            $map['date'] = $idx;
        } elseif ($map['time'] === null && (strpos($n, 'hora') !== false || strpos($n, 'horario') !== false)) {
            $map['time'] = $idx;
        } elseif ($map['campaign'] === null && strpos($n, 'campanha') !== false) {
            $map['campaign'] = $idx;
        } elseif ($map['copy'] === null && (strpos($n, 'copy') !== false || strpos($n, 'legenda') !== false || strpos($n, 'texto') !== false)) {
            $map['copy'] = $idx;
        }
    }

    return $map;
}

function getCell(array $cells, ?int $idx): string
{
    if ($idx === null || !array_key_exists($idx, $cells)) {
        return '';
    }
    return (string) $cells[$idx];
}

function parseFlexibleDateTime(string $dateTime, string $date, string $time, string $defaultMonth): ?string
{
    $combined = trim($dateTime !== '' ? $dateTime : trim($date . ' ' . $time));
    if ($combined === '') {
        return null;
    }

    // Se informou apenas dia (ex: "15") e existe mês padrão (YYYY-MM)
    if (preg_match('/^\d{1,2}$/', $date) && preg_match('/^\d{4}-\d{2}$/', $defaultMonth)) {
        $date = $defaultMonth . '-' . str_pad($date, 2, '0', STR_PAD_LEFT);
        $combined = trim($date . ' ' . $time);
    }

    $formats = [
        'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y',
        'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d',
        'd-m-Y H:i:s', 'd-m-Y H:i', 'd-m-Y',
        'd/m/y H:i', 'd/m/y',
    ];

    foreach ($formats as $fmt) {
        $dt = DateTimeImmutable::createFromFormat('!' . $fmt, $combined);
        if ($dt instanceof DateTimeImmutable) {
            // Se o formato não tinha hora, define 12:00 padrão
            if (strpos($fmt, 'H') === false) {
                $dt = $dt->setTime(12, 0, 0);
            }
            return $dt->format('Y-m-d H:i:s');
        }
    }

    return null;
}
