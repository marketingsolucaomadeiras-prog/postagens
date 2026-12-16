# Planner — Planejamento Anual de Posts (PHP / WAMP)

Sistema completo em PHP para planejamento anual de postagens em redes sociais para **4 empresas** (com Planners separados), fluxo de aprovação granular de **Copy e Imagens**, **Preview Mobile do Instagram** (Estático e Carrossel), **Dashboard de Aniversários**, download rápido de imagens/copies e **Importação via CSV**.

## Como abrir no WAMP

1. Inicie o **WampServer** (ícone verde na bandeja).
2. Abra no navegador:
   ```
   http://localhost/postagens/
   ```
3. **Zero configuração obrigatória:** na primeira abertura, o sistema cria automaticamente o banco SQLite em `data/postagens.sqlite`, cadastra os 3 perfis de usuário, as 4 empresas e postagens de exemplo (Estático, Carrossel e Idealização).

> **Prefere usar MySQL/MariaDB no WAMP?**  
> Importe `database/schema_mysql.sql` no phpMyAdmin e altere `DB_DRIVER` para `'mysql'` em `config/config.php`.

---

## Usuários Iniciais

| Perfil | Usuário | Senha | Permissões |
| :--- | :--- | :--- | :--- |
| **Social Media** | `social` | `social123` | Cria/edita/exclui posts, faz upload de imagens, importa planilhas CSV e comenta nos posts. |
| **Gestor** | `gestor` | `gestor123` | Aprova ou solicita alterações separadamente na **Copy** e nas **Imagens**, altera status para **Planejado/Publicado** e comenta. |
| **Admin** | `admin` | `admin123` | Altera informações cruciais das **4 empresas** (nome, @Instagram, data de fundação/aniversário, cor, logo, diretrizes), usuários e configurações do sistema. |

---

## Principais Recursos

- **Visual Moderno em Tailwind CSS v4 (100% Responsivo)**: layout limpo, sem poluição visual, adaptado para celulares, tablets e desktops (com menu lateral retrátil e abas no modal para alternar entre detalhes e preview do celular).
- **4 Empresas com Planners Separados**: cada empresa possui seu próprio calendário isolado no menu lateral.
- **Planejamento Anual + Calendário Mensal e Semanal (estilo Meta Ads Planner)**: barra anual com os 12 meses, alternância rápida entre visão **Semanal** e **Mensal**, filtro de **Status** e **Campanha** (ex: `CAMPANHA LUMBRELLA`).
- **Mockup de Celular (Instagram) Adaptativo**: ajusta automaticamente a altura/proporção ao formato real de cada imagem (como `1080×1350`, `1080×1080`, `16:9` etc.), com suporte a **Estático** e **Carrossel** (contador `1/N`, setas, gesto de deslizar no celular, bolinhas indicadoras e `#hashtags` em azul).
- **Reordenação Completa de Imagens**: altere a ordem de qualquer slide (imagens já enviadas ou novas) arrastando e soltando ou usando os botões `←` / `→`.
- **Aprovação de Copies e Imagens + Comentários**: aprovação independente de Copy e Arte, observações claras para ajustes e histórico de comunicação no próprio post.
- **Dashboard Inteligente**:
  - Destaque para o **aniversário de cada uma das 4 empresas** e **quantos anos ela fará naquele ano**;
  - Resumo de status dos posts (**Em Aprovação**, **Ajustes**, **Aprovados**, **Planejados**, **Idealização**);
  - Lista dos **Posts da Semana** com botões rápidos para **Copiar Copy (formatação exata)** e **Baixar Imagem / ZIP**.
- **Importação de Planilha CSV**:
  - Aceita `;` (Excel Brasil) ou `,`, UTF-8 e Windows-1252;
  - Baixe a planilha modelo diretamente em **Importar CSV**;
  - Basta preencher o **Título/Tema** (e empresa) para criar o post em estado de **Idealização**.

---

## Tailwind CSS (Opcional para personalizações futuras)

O CSS final já está compilado em `assets/css/tailwind.css`. Caso queira editar classes ou estilos em `src/input.css`, execute:

```bash
npm run build:css   # gera assets/css/tailwind.css minificado
npm run watch:css   # recompila automaticamente enquanto edita
```
