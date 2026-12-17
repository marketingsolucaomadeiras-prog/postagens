<?php
/**
 * Motor compartilhado de leitura, validação e gravação (Insert/Upsert) de planilhas CSV
 * e planilhas online do Google Sheets.
 *
 * Suporta:
 * - Planejamento Anual (datas completas ao longo dos 12 meses ou colunas Mes + Dia + Ano)
 * - Planejamento Mensal (mês padrão quando a planilha informa apenas o dia)
 * - Atualização sem duplicar (via Codigo/External_ID, ID numérico ou Empresa + Título + Data)
 */

function csvNormalizarTexto(string $str): string
{
    $str = mb_strtolower(trim($str), 'UTF-8');
    $mapa = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n',
    ];
    $str = strtr($str, $mapa);
    return preg_replace('/[^a-z0-9]+/', '', $str) ?? '';
}

function csvMapearColunas(array $cabecalho): array
{
    $mapa = [
        'external_ref' => null,
        'id' => null,
        'title' => null,
        'company' => null,
        'type' => null,
        'month' => null,
        'date' => null,
        'time' => null,
        'datetime' => null,
        'campaign' => null,
        'status' => null,
        'copy' => null,
    ];

    foreach ($cabecalho as $idx => $h) {
        $n = csvNormalizarTexto((string) $h);
        if ($mapa['external_ref'] === null && (strpos($n, 'codigo') !== false || strpos($n, 'chave') !== false || strpos($n, 'ref') !== false || $n === 'externalid')) {
            $mapa['external_ref'] = $idx;
        } elseif ($mapa['id'] === null && $n === 'id') {
            $mapa['id'] = $idx;
        } elseif ($mapa['title'] === null && (strpos($n, 'titulo') !== false || strpos($n, 'tema') !== false || $n === 'post')) {
            $mapa['title'] = $idx;
        } elseif ($mapa['company'] === null && (strpos($n, 'empresa') !== false || strpos($n, 'cliente') !== false || strpos($n, 'marca') !== false)) {
            $mapa['company'] = $idx;
        } elseif ($mapa['type'] === null && (strpos($n, 'tipo') !== false || strpos($n, 'formato') !== false)) {
            $mapa['type'] = $idx;
        } elseif ($mapa['datetime'] === null && (strpos($n, 'datahora') !== false || strpos($n, 'dataehora') !== false || strpos($n, 'agendamento') !== false)) {
            $mapa['datetime'] = $idx;
        } elseif ($mapa['month'] === null && ($n === 'mes' || $n === 'month')) {
            $mapa['month'] = $idx;
        } elseif ($mapa['date'] === null && (strpos($n, 'data') !== false || $n === 'dia')) {
            $mapa['date'] = $idx;
        } elseif ($mapa['time'] === null && (strpos($n, 'hora') !== false || strpos($n, 'horario') !== false)) {
            $mapa['time'] = $idx;
        } elseif ($mapa['campaign'] === null && strpos($n, 'campanha') !== false) {
            $mapa['campaign'] = $idx;
        } elseif ($mapa['status'] === null && ($n === 'status' || $n === 'estado' || $n === 'categoria')) {
            $mapa['status'] = $idx;
        } elseif ($mapa['copy'] === null && ($n === 'copy' || strpos($n, 'legenda') !== false || strpos($n, 'texto') !== false)) {
            $mapa['copy'] = $idx;
        }
    }

    return $mapa;
}

function csvLerCelula(array $celulas, ?int $idx): string
{
    if ($idx === null || !array_key_exists($idx, $celulas)) {
        return '';
    }
    return (string) $celulas[$idx];
}

function csvInterpretarMes(string $mesBruto): ?int
{
    $n = csvNormalizarTexto($mesBruto);
    if ($n === '') {
        return null;
    }
    if (preg_match('/^(\d{1,2})/', $n, $m)) {
        $num = (int) $m[1];
        if ($num >= 1 && $num <= 12) {
            return $num;
        }
    }
    $mapaMeses = [
        'jan' => 1, 'janeiro' => 1,
        'fev' => 2, 'fevereiro' => 2,
        'mar' => 3, 'marco' => 3,
        'abr' => 4, 'abril' => 4,
        'mai' => 5, 'maio' => 5,
        'jun' => 6, 'junho' => 6,
        'jul' => 7, 'julho' => 7,
        'ago' => 8, 'agosto' => 8,
        'set' => 9, 'setembro' => 9,
        'out' => 10, 'outubro' => 10,
        'nov' => 11, 'novembro' => 11,
        'dez' => 12, 'dezembro' => 12,
    ];
    foreach ($mapaMeses as $k => $v) {
        if (strpos($n, $k) === 0) {
            return $v;
        }
    }
    return null;
}

function csvInterpretarStatus(string $statusBruto, string $copy): string
{
    $n = csvNormalizarTexto($statusBruto);
    if ($n === '') {
        return trim($copy) === '' ? 'idealizacao' : 'aguardando_aprovacao';
    }
    if (strpos($n, 'aagendar') !== false || strpos($n, 'paraagendar') !== false || strpos($n, 'liberado') !== false) {
        return 'a_agendar';
    }
    if (strpos($n, 'agendado') !== false || strpos($n, 'agendadado') !== false || strpos($n, 'programado') !== false) {
        return 'agendado';
    }
    if (strpos($n, 'idealiz') !== false || strpos($n, 'rascunho') !== false) {
        return 'idealizacao';
    }
    if (strpos($n, 'ajust') !== false || strpos($n, 'altera') !== false) {
        return 'ajustes';
    }
    if (strpos($n, 'aprovado') !== false) {
        return 'aprovado';
    }
    if (strpos($n, 'aprovac') !== false || strpos($n, 'aguardando') !== false) {
        return 'aguardando_aprovacao';
    }
    if (strpos($n, 'planejado') !== false) {
        return 'planejado';
    }
    if (strpos($n, 'publicado') !== false) {
        return 'publicado';
    }
    return trim($copy) === '' ? 'idealizacao' : 'aguardando_aprovacao';
}

function csvInterpretarDataHora(string $dataHora, string $data, string $hora, string $mesCol, string $mesPadrao, int $anoPadrao): ?string
{
    $horaLimpa = trim($hora);
    $dataLimpa = trim($data);
    $combinado = trim($dataHora !== '' ? $dataHora : trim($dataLimpa . ' ' . $horaLimpa));

    if ($combinado === '') {
        // Caso tenha apenas coluna Mes (ex: "Março" sem dia), não inventa data mas mantém sem data
        return null;
    }

    // Se informou apenas dia numérico (ex: "15") e existe coluna Mes ou mesPadrao
    if (preg_match('/^\d{1,2}$/', $dataLimpa)) {
        $mesNum = csvInterpretarMes($mesCol);
        if ($mesNum !== null) {
            $dataLimpa = sprintf('%04d-%02d-%02d', $anoPadrao, $mesNum, (int) $dataLimpa);
            $combinado = trim($dataLimpa . ' ' . $horaLimpa);
        } elseif (preg_match('/^\d{4}-\d{2}$/', $mesPadrao)) {
            $dataLimpa = $mesPadrao . '-' . str_pad($dataLimpa, 2, '0', STR_PAD_LEFT);
            $combinado = trim($dataLimpa . ' ' . $horaLimpa);
        }
    }

    // Se informou DD/MM (sem ano) -> usa $anoPadrao
    if (preg_match('/^(\d{1,2})\/(\d{1,2})$/', $dataLimpa, $m)) {
        $dataLimpa = sprintf('%04d-%02d-%02d', $anoPadrao, (int) $m[2], (int) $m[1]);
        $combinado = trim($dataLimpa . ' ' . $horaLimpa);
    }

    $formatos = [
        'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y',
        'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d',
        'd-m-Y H:i:s', 'd-m-Y H:i', 'd-m-Y',
        'd/m/y H:i', 'd/m/y',
    ];

    foreach ($formatos as $fmt) {
        $dt = DateTimeImmutable::createFromFormat('!' . $fmt, $combinado);
        if ($dt instanceof DateTimeImmutable) {
            if (strpos($fmt, 'H') === false) {
                $dt = $dt->setTime(12, 0, 0);
            }
            return $dt->format('Y-m-d H:i:s');
        }
    }

    return null;
}

/**
 * Analisa conteúdo CSV bruto (de arquivo local ou Google Sheets) e retorna linhas estruturadas,
 * já indicando se cada linha será inserida como nova ou atualizará um post existente (quando upsert=true).
 */
function analisarConteudoCsv(PDO $pdo, string $conteudoBruto, array $opcoes = []): array
{
    $empresaPadraoId = (int) ($opcoes['default_company_id'] ?? 0);
    $mesPadrao = trim((string) ($opcoes['default_month'] ?? ''));
    $anoPadrao = (int) ($opcoes['default_year'] ?? date('Y'));
    if ($anoPadrao < 2020 || $anoPadrao > 2050) {
        $anoPadrao = (int) date('Y');
    }
    $atualizarExistentes = !empty($opcoes['upsert_existing']);

    // Remove BOM UTF-8 e normaliza encoding Windows-1252 / ISO-8859-1
    $conteudoBruto = preg_replace('/^\xEF\xBB\xBF/', '', $conteudoBruto);
    if (!mb_check_encoding($conteudoBruto, 'UTF-8')) {
        $conteudoBruto = mb_convert_encoding($conteudoBruto, 'UTF-8', 'Windows-1252, ISO-8859-1');
    }

    $fimPrimeira = strpos($conteudoBruto, "\n");
    $primeiraLinha = $fimPrimeira !== false ? substr($conteudoBruto, 0, $fimPrimeira) : $conteudoBruto;
    $delimitador = substr_count($primeiraLinha, ';') >= substr_count($primeiraLinha, ',') ? ';' : ',';

    $tmp = fopen('php://temp', 'r+');
    fwrite($tmp, $conteudoBruto);
    rewind($tmp);

    $cabecalho = fgetcsv($tmp, 0, $delimitador);
    if (!$cabecalho || count($cabecalho) < 1) {
        fclose($tmp);
        throw new RuntimeException('Não foi possível ler o cabeçalho da planilha CSV.');
    }

    $mapaColunas = csvMapearColunas($cabecalho);
    if ($mapaColunas['title'] === null) {
        fclose($tmp);
        throw new RuntimeException('Coluna "Titulo" (ou "Tema") não encontrada no cabeçalho. Confira o modelo da planilha.');
    }

    // Mapa das empresas cadastradas
    $empresas = getAllCompanies();
    $empresasPorId = [];
    $empresasPorNome = [];
    foreach ($empresas as $c) {
        $empresasPorId[(int) $c['id']] = $c;
        $empresasPorNome[csvNormalizarTexto($c['name'])] = $c;
        $empresasPorNome[csvNormalizarTexto($c['slug'])] = $c;
        $empresasPorNome[csvNormalizarTexto(ltrim($c['instagram_handle'], '@'))] = $c;
    }

    // Índices rápidos de posts já existentes para evitar duplicatas na sincronização
    $existentesPorId = [];
    $existentesPorRef = [];
    $existentesPorChave = [];
    if ($atualizarExistentes) {
        $todos = $pdo->query('SELECT id, company_id, title, scheduled_at, external_ref FROM posts')->fetchAll();
        foreach ($todos as $p) {
            $existentesPorId[(int) $p['id']] = (int) $p['id'];
            if (!empty($p['external_ref'])) {
                $existentesPorRef[mb_strtolower(trim((string) $p['external_ref']), 'UTF-8')] = (int) $p['id'];
            }
            $dataChave = !empty($p['scheduled_at']) ? substr((string) $p['scheduled_at'], 0, 10) : '';
            $sig = ((int) $p['company_id']) . '|' . csvNormalizarTexto((string) $p['title']) . '|' . $dataChave;
            $existentesPorChave[$sig] = (int) $p['id'];
        }
    }

    $linhas = [];
    $numLinha = 1;
    while (($celulas = fgetcsv($tmp, 0, $delimitador)) !== false) {
        $numLinha++;
        if (trim(implode('', $celulas)) === '') {
            continue;
        }

        $extRef = trim(csvLerCelula($celulas, $mapaColunas['external_ref']));
        $idCol = trim(csvLerCelula($celulas, $mapaColunas['id']));
        $titulo = trim(csvLerCelula($celulas, $mapaColunas['title']));
        $copy = str_replace(["\r\n", "\r"], "\n", csvLerCelula($celulas, $mapaColunas['copy']));
        $campanha = trim(csvLerCelula($celulas, $mapaColunas['campaign']));
        $empresaBruta = trim(csvLerCelula($celulas, $mapaColunas['company']));
        $tipoBruto = trim(csvLerCelula($celulas, $mapaColunas['type']));
        $mesCol = trim(csvLerCelula($celulas, $mapaColunas['month']));
        $dataBruta = trim(csvLerCelula($celulas, $mapaColunas['date']));
        $horaBruta = trim(csvLerCelula($celulas, $mapaColunas['time']));
        $dataHoraBruta = trim(csvLerCelula($celulas, $mapaColunas['datetime']));
        $statusBruto = trim(csvLerCelula($celulas, $mapaColunas['status']));

        // Resolve empresa
        $empresaResolvida = null;
        if ($empresaBruta !== '') {
            $normComp = csvNormalizarTexto($empresaBruta);
            if (isset($empresasPorNome[$normComp])) {
                $empresaResolvida = $empresasPorNome[$normComp];
            } elseif (ctype_digit($empresaBruta) && isset($empresasPorId[(int) $empresaBruta])) {
                $empresaResolvida = $empresasPorId[(int) $empresaBruta];
            } else {
                foreach ($empresas as $c) {
                    $nc = csvNormalizarTexto($c['name']);
                    if ($normComp !== '' && (strpos($nc, $normComp) !== false || strpos($normComp, $nc) !== false)) {
                        $empresaResolvida = $c;
                        break;
                    }
                }
            }
        }
        if (!$empresaResolvida && $empresaPadraoId > 0 && isset($empresasPorId[$empresaPadraoId])) {
            $empresaResolvida = $empresasPorId[$empresaPadraoId];
        }

        $normTipo = csvNormalizarTexto($tipoBruto);
        $tipoPost = (strpos($normTipo, 'carrossel') !== false || strpos($normTipo, 'carousel') !== false)
            ? 'carrossel'
            : 'estatico';

        $agendadoEm = csvInterpretarDataHora($dataHoraBruta, $dataBruta, $horaBruta, $mesCol, $mesPadrao, $anoPadrao);
        $status = csvInterpretarStatus($statusBruto, $copy);

        $erro = null;
        if ($titulo === '') {
            $erro = 'Título/Tema em branco.';
        } elseif (!$empresaResolvida) {
            $erro = 'Empresa não reconhecida ("' . $empresaBruta . '"). Selecione uma empresa padrão ou ajuste o nome.';
        }

        // Verifica se corresponde a um post já existente (para atualizar em vez de duplicar)
        $matchPostId = 0;
        if (!$erro && $atualizarExistentes) {
            if ($extRef !== '' && isset($existentesPorRef[mb_strtolower($extRef, 'UTF-8')])) {
                $matchPostId = $existentesPorRef[mb_strtolower($extRef, 'UTF-8')];
            } elseif (ctype_digit($idCol) && isset($existentesPorId[(int) $idCol])) {
                $matchPostId = $existentesPorId[(int) $idCol];
            } else {
                $dataChave = $agendadoEm ? substr($agendadoEm, 0, 10) : '';
                $sig = ((int) $empresaResolvida['id']) . '|' . csvNormalizarTexto($titulo) . '|' . $dataChave;
                if (isset($existentesPorChave[$sig])) {
                    $matchPostId = $existentesPorChave[$sig];
                }
            }
        }

        $linhas[] = [
            'line' => $numLinha,
            'external_ref' => $extRef,
            'match_post_id' => $matchPostId,
            'action' => $matchPostId > 0 ? 'update' : 'create',
            'title' => $titulo,
            'company_id' => $empresaResolvida ? (int) $empresaResolvida['id'] : 0,
            'company_name' => $empresaResolvida ? $empresaResolvida['name'] : ($empresaBruta ?: 'Não definida'),
            'post_type' => $tipoPost,
            'scheduled_at' => $agendadoEm,
            'campaign' => $campanha,
            'copy' => $copy,
            'status' => $status,
            'error' => $erro,
        ];
    }
    fclose($tmp);

    $validas = array_filter($linhas, fn($r) => empty($r['error']));
    $novas = count(array_filter($validas, fn($r) => $r['action'] === 'create'));
    $atualizacoes = count(array_filter($validas, fn($r) => $r['action'] === 'update'));

    return [
        'delimiter' => $delimitador,
        'total' => count($linhas),
        'valid' => count($validas),
        'to_create' => $novas,
        'to_update' => $atualizacoes,
        'errors' => count($linhas) - count($validas),
        'rows' => $linhas,
    ];
}

/**
 * Grava as linhas analisadas no banco de dados (inserindo novas e opcionalmente atualizando existentes).
 */
function persistirLinhasNoBanco(PDO $pdo, array $linhas, int $usuarioId, bool $permitirUpdate = true): array
{
    $statusPermitidos = ['idealizacao', 'aguardando_aprovacao', 'ajustes', 'aprovado', 'a_agendar', 'agendado', 'planejado', 'publicado'];
    $empresas = getAllCompanies();
    $empresasPorId = [];
    foreach ($empresas as $c) {
        $empresasPorId[(int) $c['id']] = true;
    }

    $criados = 0;
    $atualizados = 0;
    $ignorados = 0;
    $agora = date('Y-m-d H:i:s');

    $pdo->beginTransaction();
    try {
        $stmtInsert = $pdo->prepare('
            INSERT INTO posts (
                company_id, title, copy, post_type, scheduled_at, campaign,
                status, copy_status, image_status, external_ref, created_by, updated_by
            ) VALUES (
                :company_id, :title, :copy, :post_type, :scheduled_at, :campaign,
                :status, :copy_status, :image_status, :external_ref, :created_by, :updated_by
            )
        ');

        $stmtUpdate = $pdo->prepare('
            UPDATE posts
            SET company_id = :company_id,
                title = :title,
                copy = :copy,
                post_type = :post_type,
                scheduled_at = :scheduled_at,
                campaign = :campaign,
                status = :status,
                external_ref = COALESCE(NULLIF(:external_ref, \'\'), external_ref),
                updated_by = :updated_by,
                updated_at = :updated_at
            WHERE id = :id
        ');

        foreach ($linhas as $row) {
            if (!empty($row['error'])) {
                $ignorados++;
                continue;
            }
            $cid = (int) ($row['company_id'] ?? 0);
            $titulo = trim((string) ($row['title'] ?? ''));
            if ($cid <= 0 || empty($empresasPorId[$cid]) || $titulo === '') {
                $ignorados++;
                continue;
            }

            $copy = str_replace(["\r\n", "\r"], "\n", (string) ($row['copy'] ?? ''));
            $tipo = ($row['post_type'] ?? 'estatico') === 'carrossel' ? 'carrossel' : 'estatico';
            $agendado = !empty($row['scheduled_at']) ? (string) $row['scheduled_at'] : null;
            $campanha = trim((string) ($row['campaign'] ?? ''));
            $extRef = trim((string) ($row['external_ref'] ?? ''));
            $stRaw = (string) ($row['status'] ?? '');
            $status = in_array($stRaw, $statusPermitidos, true)
                ? $stRaw
                : (trim($copy) === '' ? 'idealizacao' : 'aguardando_aprovacao');

            $matchId = $permitirUpdate ? (int) ($row['match_post_id'] ?? 0) : 0;

            if ($matchId > 0) {
                $stmtUpdate->execute([
                    'company_id' => $cid,
                    'title' => $titulo,
                    'copy' => $copy,
                    'post_type' => $tipo,
                    'scheduled_at' => $agendado,
                    'campaign' => $campanha,
                    'status' => $status,
                    'external_ref' => $extRef,
                    'updated_by' => $usuarioId,
                    'updated_at' => $agora,
                    'id' => $matchId,
                ]);
                $atualizados++;
            } else {
                $jaAprovado = in_array($status, ['aprovado', 'a_agendar', 'agendado', 'planejado', 'publicado'], true);
                $stmtInsert->execute([
                    'company_id' => $cid,
                    'title' => $titulo,
                    'copy' => $copy,
                    'post_type' => $tipo,
                    'scheduled_at' => $agendado,
                    'campaign' => $campanha,
                    'status' => $status,
                    'copy_status' => $jaAprovado ? 'aprovado' : 'pendente',
                    'image_status' => $jaAprovado ? 'aprovado' : 'pendente',
                    'external_ref' => $extRef !== '' ? $extRef : null,
                    'created_by' => $usuarioId,
                    'updated_by' => $usuarioId,
                ]);
                $criados++;
            }
        }

        $pdo->commit();
        return ['created' => $criados, 'updated' => $atualizados, 'skipped' => $ignorados];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
