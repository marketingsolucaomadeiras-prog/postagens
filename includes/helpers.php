<?php
/**
 * Funções utilitárias globais:
 * - Sanitização HTML e resposta JSON
 * - Leitura de empresas e configurações
 * - Formatação de datas em português (PT-BR)
 * - Cálculo de aniversário e idade da empresa no ano selecionado
 * - Metadados visuais (Tailwind CSS) de status e aprovações
 * - Upload seguro de imagens
 */

/**
 * Escapa texto para exibição segura em HTML (previne XSS).
 */
function e(?string $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Envia uma resposta JSON padronizada em UTF-8 e encerra a execução.
 */
function jsonResponse(array $dados, int $codigoHttp = 200): void
{
    http_response_code($codigoHttp);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Busca todas as configurações globais gravadas na tabela system_settings.
 */
function getSystemSettings(): array
{
    $pdo = getDB();
    $linhas = $pdo->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll();
    $config = [];
    foreach ($linhas as $linha) {
        $config[$linha['setting_key']] = $linha['setting_value'];
    }
    return $config;
}

/**
 * Lista todas as empresas cadastradas ordenadas por ID.
 */
function getAllCompanies(): array
{
    $pdo = getDB();
    return $pdo->query('SELECT * FROM companies ORDER BY id ASC')->fetchAll();
}

/**
 * Busca uma empresa específica pelo ID.
 */
function getCompanyById(int $id): ?array
{
    $pdo = getDB();
    $stmt = $pdo->prepare('SELECT * FROM companies WHERE id = ?');
    $stmt->execute([$id]);
    $empresa = $stmt->fetch();
    return $empresa ?: null;
}

/**
 * Retorna os nomes completos dos 12 meses em português.
 */
function monthNamesPt(): array
{
    return [
        1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
        5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
        9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro',
    ];
}

/**
 * Retorna abreviação de 3 letras do dia da semana (1 = Seg ... 7 = Dom).
 */
function weekdayShortPt(int $diaIso): string
{
    $mapa = [
        1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui',
        5 => 'Sex', 6 => 'Sáb', 7 => 'Dom',
    ];
    return $mapa[$diaIso] ?? '';
}

/**
 * Retorna rótulo, cor de destaque e classes Tailwind para o status geral de um post.
 */
function statusMeta(string $status): array
{
    return match ($status) {
        'idealizacao' => [
            'label' => 'Idealização',
            'badge' => 'border border-neutral-900/20 bg-neutral-100 text-neutral-700 dark:border-neutral-200/20 dark:bg-neutral-800 dark:text-neutral-200',
            'dot' => 'bg-neutral-500',
            'color' => '#737373',
        ],
        'aguardando_aprovacao' => [
            'label' => 'Em Aprovação',
            'badge' => 'border border-amber-700/30 bg-amber-50 text-amber-900 dark:border-amber-400/30 dark:bg-amber-950/60 dark:text-amber-200',
            'dot' => 'bg-amber-600',
            'color' => '#D97706',
        ],
        'ajustes' => [
            'label' => 'Ajustes',
            'badge' => 'border border-red-700/35 bg-red-50 text-red-800 dark:border-red-400/35 dark:bg-red-950/60 dark:text-red-200',
            'dot' => 'bg-[#D92B2B]',
            'color' => '#DC2626',
        ],
        'aprovado' => [
            'label' => 'Aprovado',
            'badge' => 'border border-emerald-700/30 bg-emerald-50 text-emerald-900 dark:border-emerald-400/30 dark:bg-emerald-950/60 dark:text-emerald-200',
            'dot' => 'bg-emerald-600',
            'color' => '#059669',
        ],
        'a_agendar' => [
            'label' => 'A Agendar',
            'badge' => 'border border-cyan-700/30 bg-cyan-50 text-cyan-900 dark:border-cyan-400/30 dark:bg-cyan-950/60 dark:text-cyan-200',
            'dot' => 'bg-cyan-600',
            'color' => '#0891B2',
        ],
        'agendado' => [
            'label' => 'Agendado',
            'badge' => 'border border-indigo-700/30 bg-indigo-50 text-indigo-900 dark:border-indigo-400/30 dark:bg-indigo-950/60 dark:text-indigo-200',
            'dot' => 'bg-indigo-600',
            'color' => '#4F46E5',
        ],
        'planejado' => [
            'label' => 'Planejado',
            'badge' => 'border border-blue-700/30 bg-blue-50 text-blue-900 dark:border-blue-400/30 dark:bg-blue-950/60 dark:text-blue-200',
            'dot' => 'bg-blue-700',
            'color' => '#2563EB',
        ],
        'publicado' => [
            'label' => 'Publicado',
            'badge' => 'border border-neutral-900 bg-neutral-900 text-white dark:border-neutral-100 dark:bg-neutral-100 dark:text-neutral-900',
            'dot' => 'bg-neutral-900 dark:bg-neutral-100',
            'color' => '#111111',
        ],
        default => [
            'label' => ucfirst($status),
            'badge' => 'border border-neutral-900/20 bg-neutral-100 text-neutral-700 dark:border-neutral-200/20 dark:bg-neutral-800 dark:text-neutral-200',
            'dot' => 'bg-neutral-400',
            'color' => '#737373',
        ],
    };
}

/**
 * Retorna rótulo e classes sutis (Claro e Escuro) para aprovação individual.
 */
function approvalStatusMeta(string $status): array
{
    return match ($status) {
        'aprovado' => [
            'label' => 'Aprovado',
            'class' => 'border border-emerald-700/25 bg-emerald-50/70 text-emerald-900 dark:border-emerald-400/30 dark:bg-emerald-950/50 dark:text-emerald-200',
        ],
        'alteracao_solicitada' => [
            'label' => 'Ajustar',
            'class' => 'border border-red-700/30 bg-red-50/80 text-red-800 dark:border-red-400/30 dark:bg-red-950/50 dark:text-red-200',
        ],
        default => [
            'label' => 'Pendente',
            'class' => 'border border-neutral-900/15 bg-neutral-100/70 text-neutral-700 dark:border-neutral-200/20 dark:bg-neutral-800/70 dark:text-neutral-300',
        ],
    };
}

/**
 * Calcula a data de aniversário da empresa, quantos anos ela completará no ano de referência
 * e a contagem regressiva em dias em relação à data de hoje.
 */
function calculateCompanyBirthday(array $empresa, int $anoReferencia): array
{
    $dataFundacaoRaw = $empresa['founded_date'] ?? date('Y-m-d');
    $fundacao = DateTimeImmutable::createFromFormat('Y-m-d', substr($dataFundacaoRaw, 0, 10));
    if (!$fundacao) {
        $fundacao = new DateTimeImmutable('today');
    }

    $anoFundacao = (int) $fundacao->format('Y');
    $mes = (int) $fundacao->format('m');
    $dia = (int) $fundacao->format('d');

    // Ajusta 29 de fevereiro caso o ano de referência não seja bissexto
    if ($mes === 2 && $dia === 29 && !checkdate(2, 29, $anoReferencia)) {
        $dia = 28;
    }

    $aniversarioNoAno = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $anoReferencia, $mes, $dia));
    $hoje = new DateTimeImmutable('today');
    $idadeNoAno = max(0, $anoReferencia - $anoFundacao);
    $diferencaDias = (int) $hoje->diff($aniversarioNoAno)->format('%r%a');

    if ($diferencaDias === 0) {
        $textoContagem = 'É hoje! 🎉';
        $estado = 'today';
    } elseif ($diferencaDias > 0 && $diferencaDias <= 30) {
        $textoContagem = $diferencaDias === 1 ? 'Amanhã!' : "Em {$diferencaDias} dias";
        $estado = 'soon';
    } elseif ($diferencaDias > 30) {
        $textoContagem = "Em {$diferencaDias} dias";
        $estado = 'upcoming';
    } else {
        $diasAtras = abs($diferencaDias);
        $textoContagem = $diasAtras === 1 ? 'Foi ontem' : "Há {$diasAtras} dias";
        $estado = 'past';
    }

    $mesesPt = monthNamesPt();
    $dataFormatada = sprintf('%02d de %s', $dia, $mesesPt[$mes] ?? '');

    return [
        'founded_year' => $anoFundacao,
        'founded_formatted' => $fundacao->format('d/m/Y'),
        'anniversary_date' => $aniversarioNoAno->format('Y-m-d'),
        'anniversary_month' => $mes,
        'anniversary_day' => $dia,
        'anniversary_formatted' => $dataFormatada,
        'age_in_year' => $idadeNoAno,
        'diff_days' => $diferencaDias,
        'countdown_text' => $textoContagem,
        'state' => $estado,
    ];
}

/**
 * Gera um identificador amigável (slug) para nomes de arquivos e URLs.
 */
function slugify(string $texto): string
{
    $texto = mb_strtolower(trim($texto), 'UTF-8');
    $mapa = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n',
    ];
    $texto = strtr($texto, $mapa);
    $texto = preg_replace('/[^a-z0-9]+/', '-', $texto);
    return trim((string) $texto, '-') ?: 'arquivo';
}

/**
 * Anexa em lote as imagens (ordenadas por sort_order) e os comentários de uma lista de posts.
 */
function getPostsWithRelations(PDO $pdo, array $posts): array
{
    if (empty($posts)) {
        return [];
    }

    $ids = array_map(fn($p) => (int) $p['id'], $posts);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $stmtImgs = $pdo->prepare("SELECT * FROM post_images WHERE post_id IN ($placeholders) ORDER BY sort_order ASC, id ASC");
    $stmtImgs->execute($ids);
    $imagensPorPost = [];
    foreach ($stmtImgs->fetchAll() as $img) {
        $imagensPorPost[(int) $img['post_id']][] = $img;
    }

    $stmtComentarios = $pdo->prepare("
        SELECT c.*, u.name AS user_name, u.role AS user_role
        FROM post_comments c
        LEFT JOIN users u ON u.id = c.user_id
        WHERE c.post_id IN ($placeholders)
        ORDER BY c.created_at ASC, c.id ASC
    ");
    $stmtComentarios->execute($ids);
    $comentariosPorPost = [];
    foreach ($stmtComentarios->fetchAll() as $cm) {
        $comentariosPorPost[(int) $cm['post_id']][] = $cm;
    }

    foreach ($posts as &$post) {
        $pid = (int) $post['id'];
        $post['images'] = $imagensPorPost[$pid] ?? [];
        $post['comments'] = $comentariosPorPost[$pid] ?? [];
        // Decodifica as redes da programação oficial (Instagram, Facebook, LinkedIn)
        $targets = [];
        if (!empty($post['publish_targets'])) {
            $dec = json_decode((string) $post['publish_targets'], true);
            if (is_array($dec)) {
                $targets = $dec;
            }
        }
        $post['publish_targets_parsed'] = $targets;
    }
    unset($post);

    return $posts;
}

/**
 * Valida tamanho, extensão e tipo MIME e salva a imagem enviada na pasta de destino.
 */
function saveUploadedImage(array $arquivo, string $pastaDestino, string $prefixoUrl, string $prefixoNome = 'img'): array
{
    if (($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Falha no envio do arquivo (código ' . ($arquivo['error'] ?? -1) . ').');
    }

    if (($arquivo['size'] ?? 0) > MAX_IMAGE_SIZE) {
        throw new RuntimeException('A imagem excede o limite de 15 MB.');
    }

    $nomeOriginal = basename((string) ($arquivo['name'] ?? 'imagem.png'));
    $extensao = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));
    if (!in_array($extensao, ALLOWED_IMAGE_EXTENSIONS, true)) {
        throw new RuntimeException("Formato de imagem não suportado (.{$extensao}). Use JPG, PNG, WEBP, GIF ou SVG.");
    }

    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $arquivo['tmp_name']) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $mimeValido = in_array($mime, ALLOWED_IMAGE_MIMES, true)
            || ($extensao === 'svg' && in_array($mime, ['text/plain', 'text/xml', 'application/xml', 'image/svg+xml'], true));
        if ($mime && !$mimeValido) {
            throw new RuntimeException("Tipo de arquivo inválido ({$mime}).");
        }
    }

    if (!is_dir($pastaDestino)) {
        mkdir($pastaDestino, 0775, true);
    }

    $nomeSeguro = $prefixoNome . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extensao;
    $caminhoFinal = rtrim($pastaDestino, '/\\') . DIRECTORY_SEPARATOR . $nomeSeguro;

    if (!move_uploaded_file($arquivo['tmp_name'], $caminhoFinal)) {
        throw new RuntimeException('Não foi possível salvar a imagem no servidor.');
    }

    return [
        'file_path' => rtrim($prefixoUrl, '/') . '/' . $nomeSeguro,
        'original_name' => $nomeOriginal,
    ];
}
