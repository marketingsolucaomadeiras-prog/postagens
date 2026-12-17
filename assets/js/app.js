/**
 * Utilitários Globais do PostFlow Planner (Módulo App)
 *
 * Responsabilidades:
 * - Escapar texto HTML com segurança
 * - Formatar legenda do Instagram (destacando #hashtags e @menções)
 * - Copiar copy preservando exatamente quebras de linha, espaços e emojis
 * - Exibir notificações temporárias (toast)
 * - Fornecer metadados visuais (classes Tailwind) para status e aprovações
 */

window.App = (function () {
    // Mapa de estilos Minimalistas + Construtivistas (Claro e Escuro)
    const MAPA_STATUS = {
        idealizacao: {
            label: 'Idealização',
            badge: 'border border-neutral-900/20 bg-neutral-100 text-neutral-700 dark:border-neutral-200/20 dark:bg-neutral-800 dark:text-neutral-200',
            dot: 'bg-neutral-500',
            color: '#737373',
        },
        aguardando_aprovacao: {
            label: 'Em Aprovação',
            badge: 'border border-amber-700/30 bg-amber-50 text-amber-900 dark:border-amber-400/30 dark:bg-amber-950/60 dark:text-amber-200',
            dot: 'bg-amber-600',
            color: '#D97706',
        },
        ajustes: {
            label: 'Ajustes',
            badge: 'border border-red-700/35 bg-red-50 text-red-800 dark:border-red-400/35 dark:bg-red-950/60 dark:text-red-200',
            dot: 'bg-[#D92B2B]',
            color: '#DC2626',
        },
        aprovado: {
            label: 'Aprovado',
            badge: 'border border-emerald-700/30 bg-emerald-50 text-emerald-900 dark:border-emerald-400/30 dark:bg-emerald-950/60 dark:text-emerald-200',
            dot: 'bg-emerald-600',
            color: '#059669',
        },
        a_agendar: {
            label: 'A Agendar',
            badge: 'border border-cyan-700/30 bg-cyan-50 text-cyan-900 dark:border-cyan-400/30 dark:bg-cyan-950/60 dark:text-cyan-200',
            dot: 'bg-cyan-600',
            color: '#0891B2',
        },
        agendado: {
            label: 'Agendado',
            badge: 'border border-indigo-700/30 bg-indigo-50 text-indigo-900 dark:border-indigo-400/30 dark:bg-indigo-950/60 dark:text-indigo-200',
            dot: 'bg-indigo-600',
            color: '#4F46E5',
        },
        planejado: {
            label: 'Planejado',
            badge: 'border border-blue-700/30 bg-blue-50 text-blue-900 dark:border-blue-400/30 dark:bg-blue-950/60 dark:text-blue-200',
            dot: 'bg-blue-700',
            color: '#2563EB',
        },
        publicado: {
            label: 'Publicado',
            badge: 'border border-neutral-900 bg-neutral-900 text-white dark:border-neutral-100 dark:bg-neutral-100 dark:text-neutral-900',
            dot: 'bg-neutral-900 dark:bg-neutral-100',
            color: '#525252',
        },
    };

    // Mapa de estilos sutis (Claro e Escuro) para aprovação individual
    const MAPA_APROVACAO = {
        pendente: {
            label: 'Pendente',
            cls: 'border border-neutral-900/15 bg-neutral-100/70 text-neutral-700 dark:border-neutral-200/20 dark:bg-neutral-800/70 dark:text-neutral-300',
        },
        aprovado: {
            label: 'Aprovado',
            cls: 'border border-emerald-700/25 bg-emerald-50/70 text-emerald-900 dark:border-emerald-400/30 dark:bg-emerald-950/50 dark:text-emerald-200',
        },
        alteracao_solicitada: {
            label: 'Ajustar',
            cls: 'border border-red-700/30 bg-red-50/80 text-red-800 dark:border-red-400/30 dark:bg-red-950/50 dark:text-red-200',
        },
    };

    /** Escapa caracteres especiais HTML para evitar injeção de código. */
    function escapeHtml(texto) {
        return String(texto ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /** Formata a legenda destacando #hashtags e @menções em azul do Instagram. */
    function formatarLegendaInstagram(texto) {
        const seguro = escapeHtml(texto || '');
        return seguro.replace(/(^|[\s\n])([#@][\wÀ-ÿ._]+)/g, '$1<span class="ig-hashtag">$2</span>');
    }

    /** Exibe uma notificação discreta no canto inferior direito. */
    function toast(mensagem, tipo = 'padrao') {
        const container = document.getElementById('toastContainer');
        if (!container) return;

        const estilos = {
            sucesso: 'border-emerald-700 bg-[#111111] text-white dark:bg-[#F2F1ED] dark:text-[#111111]',
            erro: 'border-[#D92B2B] bg-[#D92B2B] text-white',
            padrao: 'border-[#111111] bg-[#111111] text-white dark:border-[#F2F1ED] dark:bg-[#F2F1ED] dark:text-[#111111]',
        };
        const estilo = tipo === 'success' || tipo === 'sucesso'
            ? estilos.sucesso
            : (tipo === 'error' || tipo === 'erro' ? estilos.erro : estilos.padrao);

        const el = document.createElement('div');
        el.className = `toast-animado pointer-events-auto flex items-center gap-2 border px-4 py-2.5 text-xs font-semibold tracking-wide ${estilo}`;
        el.textContent = mensagem;
        container.appendChild(el);

        setTimeout(() => {
            el.style.opacity = '0';
            el.style.transform = 'translateY(8px)';
            el.style.transition = 'all 0.2s ease';
            setTimeout(() => el.remove(), 220);
        }, 3200);
    }

    /**
     * Copia a copy para a área de transferência mantendo exatamente quebras de linha (\n),
     * parágrafos vazios, espaços e emojis (funciona tanto em HTTPS quanto em http://localhost).
     */
    async function copyExact(texto) {
        const exato = String(texto ?? '');
        if (!exato) {
            toast('Esta postagem ainda não possui copy preenchida.', 'erro');
            return false;
        }
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(exato);
            } else {
                const area = document.createElement('textarea');
                area.value = exato;
                area.setAttribute('readonly', '');
                area.style.position = 'fixed';
                area.style.top = '-9999px';
                area.style.left = '-9999px';
                document.body.appendChild(area);
                area.focus();
                area.select();
                area.setSelectionRange(0, exato.length);
                document.execCommand('copy');
                area.remove();
            }
            toast('Copy copiada com a formatação exata!', 'sucesso');
            return true;
        } catch (err) {
            toast('Não foi possível copiar automaticamente.', 'erro');
            return false;
        }
    }

    /** Retorna rótulo e classes visuais de um status geral. */
    function statusInfo(status) {
        return MAPA_STATUS[status] || MAPA_STATUS.idealizacao;
    }

    /** Retorna rótulo e classes visuais da aprovação de Copy ou Imagem. */
    function approvalInfo(status) {
        return MAPA_APROVACAO[status] || MAPA_APROVACAO.pendente;
    }

    /** Formata data ISO (YYYY-MM-DD HH:MM:SS) para padrão brasileiro DD/MM/AAAA às HH:MM. */
    function formatDateBr(dataIso) {
        if (!dataIso) return 'Sem agendamento';
        const partes = String(dataIso).split(/[ T]/);
        const d = (partes[0] || '').split('-');
        const t = (partes[1] || '00:00').slice(0, 5);
        if (d.length !== 3) return dataIso;
        return `${d[2]}/${d[1]}/${d[0]} às ${t}`;
    }

    /** Extrai apenas o horário HH:MM de uma data ISO. */
    function formatTime(dataIso) {
        if (!dataIso) return '--:--';
        const partes = String(dataIso).split(/[ T]/);
        return (partes[1] || '--:--').slice(0, 5);
    }

    /** Retorna os dados de uma empresa carregada em APP_CONFIG pelo ID. */
    function getCompany(id) {
        const lista = (window.APP_CONFIG && window.APP_CONFIG.companies) || [];
        return lista.find(c => Number(c.id) === Number(id)) || lista[0] || null;
    }

    /** Monta a URL completa de um arquivo local ou retorna a URL caso já seja blob/http. */
    function assetUrl(caminhoRelativo) {
        if (!caminhoRelativo) return '';
        if (/^(https?:|blob:|data:)/i.test(caminhoRelativo)) return caminhoRelativo;
        const base = (window.APP_CONFIG && window.APP_CONFIG.baseUrl) || '';
        return `${base}/${String(caminhoRelativo).replace(/^\/+/, '')}`;
    }

    /**
     * Identifica o rótulo amigável da proporção de uma imagem (ex: 4:5 para 1080x1350).
     */
    function descreverProporcao(largura, altura) {
        if (!largura || !altura) return '4:5 (padrão)';
        const r = largura / altura;
        if (Math.abs(r - 0.8) < 0.04) return '4:5 (Retrato)';
        if (Math.abs(r - 1.0) < 0.04) return '1:1 (Quadrado)';
        if (Math.abs(r - (9 / 16)) < 0.04) return '9:16 (Vertical)';
        if (Math.abs(r - (16 / 9)) < 0.06) return '16:9 (Paisagem)';
        if (Math.abs(r - 1.91) < 0.08) return '1.91:1 (Horizontal)';
        return r < 1 ? 'Retrato' : 'Paisagem';
    }

    return {
        escapeHtml,
        formatarLegendaInstagram,
        toast,
        copyExact,
        statusInfo,
        approvalInfo,
        formatDateBr,
        formatTime,
        getCompany,
        assetUrl,
        descreverProporcao,
    };
})();
