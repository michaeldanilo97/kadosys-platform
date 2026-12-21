<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\MktArquivos;
use Neo\Core\Router;
use Neo\Models\Aviso;
use Neo\Models\Indicadores;
use Neo\Models\LogOperacao;
use Neo\Models\Meta;
use Neo\Models\MktMaterial;
use Neo\Models\Tv;

/**
 * Painel das TVs da empresa (marketing.tv) e o player publico que roda em
 * cada TV. O player so abre com o link secreto da tela (/tv/{token}).
 */
final class TvController extends Controller
{
    // =========================================================================
    // Painel
    // =========================================================================

    public function index(): void
    {
        $slides = Tv::slides();
        $agora = new \DateTimeImmutable();

        foreach ($slides as &$s) {
            $s['no_ar'] = Tv::noAr($s, $agora);
        }

        unset($s);

        $this->pagina('marketing.tv', 'TVs da empresa', 'mkt_tv', [
            'telas' => Tv::telas(),
            'slides' => $slides,
            'avisosTv' => Aviso::naTv(),
            'urlTv' => $this->urlAbsoluta('/tv'),
            'form' => $this->dadosDevolvidos(),
            'identidade' => Tv::identidade(),
        ]);
    }

    public function criarTela(): void
    {
        $usuario = $this->usuario();
        $d = $this->dadosTela();
        $codigo = preg_replace('/\D/', '', (string) $this->request->input('codigo', ''));

        if ($d['nome'] === '') {
            $this->voltarComErro('Dê um nome para a TV (ex.: Recepção, Fábrica - linha 2).', '/marketing/tv');
        }

        $id = Tv::criarTela($d, $usuario->id);
        LogOperacao::registrar($usuario->id, 'tv_tela_criada', $d['nome'], ['id' => $id], $this->ip());

        if ($codigo !== '' && !Tv::conectar($codigo, $id)) {
            $this->falha('A TV "' . $d['nome'] . '" foi criada, mas o código ' . $codigo . ' não vale mais. Atualize a tela da TV e digite o código novo em "Conectar".');
            $this->redirect('/marketing/tv#tela-' . $id);
        }

        $this->sucesso($codigo !== '' ? 'TV conectada! Em alguns segundos ela começa a passar a programação.' : 'TV criada. Abra o link dela na TV ou conecte por código.');
        $this->redirect('/marketing/tv#tela-' . $id);
    }

    public function atualizarTela(string $id): void
    {
        $t = $this->tela($id);
        $d = $this->dadosTela();

        if ($d['nome'] === '') {
            $this->voltarComErro('O nome da TV não pode ficar vazio.', '/marketing/tv');
        }

        Tv::atualizarTela((int) $t['id'], $d);
        Tv::recarregar((int) $t['id']);
        $this->sucesso('TV atualizada.');
        $this->redirect('/marketing/tv#tela-' . $t['id']);
    }

    public function conectar(): void
    {
        $usuario = $this->usuario();
        $codigo = preg_replace('/\D/', '', (string) $this->request->input('codigo', ''));
        $t = $this->tela((string) $this->request->input('tela_id', ''));

        if (!Tv::conectar($codigo, (int) $t['id'])) {
            $this->voltarComErro('Código inválido ou vencido. Confira os 6 números que aparecem na TV (o código troca a cada 15 minutos).', '/marketing/tv');
        }

        LogOperacao::registrar($usuario->id, 'tv_conectada', $t['nome'], ['id' => $t['id']], $this->ip());
        $this->sucesso('TV "' . $t['nome'] . '" conectada! Em alguns segundos ela começa a passar a programação.');
        $this->redirect('/marketing/tv#tela-' . $t['id']);
    }

    public function recarregarTela(string $id): void
    {
        $t = $this->tela($id);
        Tv::recarregar((int) $t['id']);
        $this->sucesso('Pedido enviado: a TV "' . $t['nome'] . '" recarrega em até 1 minuto.');
        $this->redirect('/marketing/tv#tela-' . $t['id']);
    }

    public function novoLinkTela(string $id): void
    {
        $t = $this->tela($id);
        Tv::novoToken((int) $t['id']);
        LogOperacao::registrar($this->usuario()->id, 'tv_link_trocado', $t['nome'], ['id' => $t['id']], $this->ip());
        $this->sucesso('Link trocado: o link antigo parou de funcionar. Conecte a TV de novo com o link novo ou por código.');
        $this->redirect('/marketing/tv#tela-' . $t['id']);
    }

    public function excluirTela(string $id): void
    {
        $t = $this->tela($id);
        Tv::excluirTela((int) $t['id']);
        LogOperacao::registrar($this->usuario()->id, 'tv_tela_excluida', $t['nome'], ['id' => $t['id']], $this->ip());
        $this->sucesso('TV "' . $t['nome'] . '" removida.');
        $this->redirect('/marketing/tv');
    }

    public function novoSlide(): void
    {
        $tipo = (string) $this->request->input('tipo', 'imagem');
        $this->formSlide(null, isset(Tv::TIPOS[$tipo]) ? $tipo : 'imagem');
    }

    public function editarSlide(string $id): void
    {
        $s = $this->slide($id);
        $this->formSlide($s, $s['tipo']);
    }

    private function formSlide(?array $s, string $tipo): void
    {
        $usuario = $this->usuario();
        $bases = array_filter(Indicadores::BASES, static fn ($r, $b) => Tv::podeIndicador($usuario, $b), ARRAY_FILTER_USE_BOTH);

        $this->pagina('marketing.tv-slide', $s === null ? 'Novo slide' : 'Editar slide', 'mkt_tv', [
            's' => $s,
            'tipo' => $tipo,
            'telas' => Tv::telas(),
            'materiais' => in_array($tipo, ['imagem', 'video'], true) ? Tv::materiais() : [],
            'basesIndicador' => $bases,
            'form' => $this->dadosDevolvidos(),
            'temLogoEmpresa' => Tv::identidade()['logo'] !== null,
        ]);
    }

    public function criarSlide(): void
    {
        $usuario = $this->usuario();
        $tipo = (string) $this->request->input('tipo', '');

        if (!isset(Tv::TIPOS[$tipo])) {
            $this->voltarComErro('Escolha o tipo de slide.', '/marketing/tv');
        }

        [$d, $telas, $novo] = $this->dadosSlide($tipo, null, '/marketing/tv/slides/novo?tipo=' . $tipo);
        $id = Tv::criarSlide($d, $telas, $usuario->id);
        LogOperacao::registrar($usuario->id, 'tv_slide_criado', $d['titulo'], ['id' => $id, 'tipo' => $tipo], $this->ip());
        $this->sucesso('Slide "' . $d['titulo'] . '" entrou na programação.');
        $this->redirect('/marketing/tv#slide-' . $id);
    }

    public function atualizarSlide(string $id): void
    {
        $usuario = $this->usuario();
        $s = $this->slide($id);
        [$d, $telas, $novo] = $this->dadosSlide($s['tipo'], $s, '/marketing/tv/slides/' . $s['id']);
        Tv::atualizarSlide($s['id'], $d, $telas);

        // arquivo trocado (ou passou a vir da biblioteca): o antigo sai do disco
        if ($s['arquivo'] !== null && ($novo || $d['arquivo'] === null)) {
            MktArquivos::apagar($s['arquivo']);
        }

        // fundo/logo trocados ou retirados saem do disco
        MktArquivos::apagar(...array_diff(Tv::arquivosVisual($s['visual_dados']), Tv::arquivosVisual(Tv::visual($d['visual']))));

        LogOperacao::registrar($usuario->id, 'tv_slide_alterado', $d['titulo'], ['id' => $s['id']], $this->ip());
        $this->sucesso('Slide atualizado. As TVs pegam a mudança em até 1 minuto.');
        $this->redirect('/marketing/tv#slide-' . $s['id']);
    }

    public function excluirSlide(string $id): void
    {
        $s = $this->slide($id);
        Tv::excluirSlide($s['id']);
        LogOperacao::registrar($this->usuario()->id, 'tv_slide_excluido', $s['titulo'], ['id' => $s['id']], $this->ip());
        $this->sucesso('Slide removido da programação.');
        $this->redirect('/marketing/tv');
    }

    public function alternarSlide(string $id): void
    {
        $s = $this->slide($id);
        Tv::alternar($s['id']);

        if ($this->querJson()) {
            $this->json(['ok' => true, 'ativo' => !$s['ativo']]);
        }

        $this->sucesso($s['ativo'] ? 'Slide pausado.' : 'Slide de volta na programação.');
        $this->redirect('/marketing/tv#slide-' . $s['id']);
    }

    public function ordenar(): void
    {
        $ids = array_values(array_filter(array_map('intval', (array) $this->request->input('ids', []))));
        Tv::ordenar($ids);

        if ($this->querJson()) {
            $this->json(['ok' => true]);
        }

        $this->redirect('/marketing/tv');
    }

    /** Miniatura/arquivo do slide no painel. */
    public function midiaPainel(string $id): void
    {
        $s = $this->slide($id);
        $m = $this->midiaDo($s);

        if ($m === null) {
            Router::erro(404, 'Sem arquivo', 'Este slide não tem imagem nem vídeo.', $this->config);
        }

        $this->enviarMidia($m['arquivo'], $m['mime'], false);
    }

    /** Logo da empresa e visual dos avisos nas TVs. */
    public function salvarIdentidade(): void
    {
        $usuario = $this->usuario();
        $aviso = [
            'logo' => $this->request->input('a_logo'),
            'logo_pos' => $this->request->input('a_logo_pos'),
            'logo_tam' => $this->request->input('a_logo_tam'),
            'transicao' => $this->request->input('a_transicao'),
            'transicao_seg' => $this->request->input('a_transicao_seg'),
            'duracao' => $this->request->input('a_duracao'),
            'autor' => $this->request->input('a_autor') === '1',
        ];
        $logo = null;
        $f = $this->request->files['logo_empresa'] ?? null;

        if (is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $logo = $this->salvarLogo($f);
            } catch (\InvalidArgumentException $e) {
                $this->voltarComErro($e->getMessage(), '/marketing/tv#identidade');
            }
        } elseif ($this->request->input('remover_logo') === '1') {
            $logo = false;
        }

        $antigo = Tv::salvarIdentidade($aviso, $logo, $usuario->id);

        if ($logo !== null) {
            MktArquivos::apagar($antigo);
        }

        LogOperacao::registrar($usuario->id, 'tv_identidade', 'Identidade das TVs', [], $this->ip());
        $this->sucesso('Identidade das TVs salva. As TVs pegam a mudança em até 1 minuto.');
        $this->redirect('/marketing/tv#identidade');
    }

    /** Logo da empresa no painel (ou o padrao). */
    public function logoPainel(): void
    {
        $this->enviarLogoEmpresa(false);
    }

    /** Fundo ou logo do slide, no painel. */
    public function visualPainel(string $id, string $qual): void
    {
        $this->enviarVisual($this->slide($id), $qual, false);
    }

    /** Miniatura de um material publicado (para escolher na biblioteca). */
    public function materialPrevia(string $id): void
    {
        $m = ctype_digit($id) ? MktMaterial::buscar((int) $id) : null;

        if ($m === null || !MktMaterial::publicadoValido($m)) {
            http_response_code(404);
            exit;
        }

        $arq = $m['previa'] ?? (str_starts_with((string) $m['mime'], 'image/') ? $m['arquivo'] : null);

        if ($arq === null) {
            http_response_code(404);
            exit;
        }

        $this->enviarMidia((string) $arq, $m['previa'] !== null ? 'image/jpeg' : (string) $m['mime'], false);
    }

    private function dadosTela(): array
    {
        $txt = fn (string $c, int $max) => mb_substr(trim((string) ($this->request->input($c, '') ?? '')), 0, $max);
        $letreiro = $txt('letreiro', 500);
        $local = $txt('local', 120);

        return [
            'nome' => $txt('nome', 80),
            'local' => $local === '' ? null : $local,
            'orientacao' => $this->request->input('orientacao') === 'vertical' ? 'vertical' : 'horizontal',
            'letreiro' => $letreiro === '' ? null : $letreiro,
            'mostrar_relogio' => $this->request->input('mostrar_relogio') === '1',
            'ativo' => $this->request->input('ativo', '1') === '1',
        ];
    }

    /**
     * Valida o formulario do slide.
     * @return array{0: array<string, mixed>, 1: array<int, int>, 2: bool} colunas, telas, arquivo novo?
     */
    private function dadosSlide(string $tipo, ?array $atual, string $voltar): array
    {
        $usuario = $this->usuario();
        $campos = ['titulo', 'texto', 'rodape', 'estilo', 'cor', 'duracao', 'link', 'origem', 'material_id', 'inicio', 'fim', 'dias', 'hora_ini', 'hora_fim',
            'todas_telas', 'telas', 'ativo', 'base', 'tipo_meta', 'periodo', 'limite',
            'v_fundo', 'v_cor2', 'v_escurecer', 'v_texto_cor', 'v_texto_hex', 'v_alinhar', 'v_letra', 'v_logo', 'v_logo_pos', 'v_logo_tam',
            'v_transicao', 'v_transicao_seg', 'v_video_fim', 'v_bordas', 'v_bordas_cor', 'v_ajuste'];
        $form = [];

        foreach ($campos as $c) {
            $form[$c] = $this->request->input($c);
        }

        $form = array_filter($form, static fn ($v) => $v !== null);
        $erro = fn (string $m) => $this->voltarComErro($m, $voltar, $form);
        $txt = fn (string $c, int $max) => mb_substr(trim((string) ($this->request->input($c, '') ?? '')), 0, $max);
        $nulo = static fn (string $v) => $v === '' ? null : $v;

        $estilo = (string) $this->request->input('estilo', 'energia');
        $cor = (string) $this->request->input('cor', '#0D9488');
        $duracao = (int) $this->request->input('duracao', 12);
        $dias = array_values(array_intersect(array_map('intval', (array) $this->request->input('dias', [])), array_keys(Tv::DIAS)));
        sort($dias);
        $horaIni = $this->hora($txt('hora_ini', 5));
        $horaFim = $this->hora($txt('hora_fim', 5));
        $inicio = $this->dataHora($txt('inicio', 20));
        $fim = $this->dataHora($txt('fim', 20));
        $todas = $this->request->input('todas_telas', '1') === '1';
        $telas = $todas ? [] : array_values(array_filter(array_map('intval', (array) $this->request->input('telas', []))));

        $d = [
            'tipo' => $tipo,
            'titulo' => $txt('titulo', 150),
            'texto' => $nulo($txt('texto', 800)),
            'rodape' => $nulo($txt('rodape', 150)),
            'estilo' => isset(Tv::ESTILOS[$estilo]) ? $estilo : 'energia',
            'cor' => preg_match('/^#[0-9A-Fa-f]{6}$/', $cor) ? strtoupper($cor) : '#0D9488',
            'duracao' => $duracao,
            'todas_telas' => (int) $todas,
            'inicio' => $inicio,
            'fim' => $fim,
            'dias' => $dias === [] || count($dias) === 7 ? null : implode(',', $dias),
            'hora_ini' => $horaIni,
            'hora_fim' => $horaFim,
            'ativo' => (int) ($this->request->input('ativo', '1') === '1'),
            'link' => null,
            'config' => null,
            'material_id' => null,
            'arquivo' => $atual['arquivo'] ?? null,
            'nome_original' => $atual['nome_original'] ?? null,
            'mime' => $atual['mime'] ?? null,
            'tamanho' => $atual['tamanho'] ?? null,
        ];

        match (true) {
            $d['titulo'] === '' => $erro('Dê um título ao slide (aparece no painel e, nos slides de texto, na TV).'),
            $duracao < Tv::DURACAO_MIN || $duracao > Tv::DURACAO_MAX => $erro('O tempo na tela vai de ' . Tv::DURACAO_MIN . ' a ' . Tv::DURACAO_MAX . ' segundos.'),
            ($horaIni === null) !== ($horaFim === null) => $erro('Preencha o horário de início e de fim (ou deixe os dois vazios).'),
            $horaIni !== null && $horaIni === $horaFim => $erro('O horário de início e de fim não podem ser iguais.'),
            $inicio !== null && $fim !== null && $fim <= $inicio => $erro('O fim da exibição precisa ser depois do início.'),
            !$todas && $telas === [] => $erro('Escolha pelo menos uma TV ou marque “Todas as TVs”.'),
            default => null,
        };

        $novo = false;

        switch ($tipo) {
            case 'texto':
                if ($d['texto'] === null && $d['rodape'] === null && mb_strlen($d['titulo']) < 2) {
                    $erro('Escreva o texto do slide.');
                }

                $d['arquivo'] = $d['nome_original'] = $d['mime'] = $d['tamanho'] = null;
                break;

            case 'youtube':
                $link = $txt('link', 500);

                if (MktMaterial::videoEmbutido($link) === null) {
                    $erro('Cole o link de um vídeo do YouTube ou do Vimeo.');
                }

                $d['link'] = $link;
                $d['arquivo'] = $d['nome_original'] = $d['mime'] = $d['tamanho'] = null;
                break;

            case 'indicador':
                $base = (string) $this->request->input('base', '');
                $tipoMeta = (string) $this->request->input('tipo_meta', '');
                $periodo = $this->request->input('periodo') === 'ano' ? 'ano' : 'mes';
                $limite = max(1, min(8, (int) $this->request->input('limite', 5)));

                if (!isset(Indicadores::BASES[$base], Meta::TIPOS[$tipoMeta])) {
                    $erro('Escolha a base (vendas ou faturamento) e o tipo de meta.');
                }

                // mostrar numeros na TV: so quem pode ver metas e a base escolhida
                if (!Tv::podeIndicador($usuario, $base)) {
                    $erro('Para colocar indicadores na TV você precisa ter acesso às metas e a ' . mb_strtolower(Indicadores::BASES[$base]) . '. Peça ao gestor.');
                }

                $d['config'] = json_encode(['base' => $base, 'tipo' => $tipoMeta, 'periodo' => $periodo, 'limite' => $limite], JSON_UNESCAPED_UNICODE);
                $d['arquivo'] = $d['nome_original'] = $d['mime'] = $d['tamanho'] = null;
                break;

            default: // imagem | video
                $origem = $this->request->input('origem') === 'biblioteca' ? 'biblioteca' : 'upload';

                if ($origem === 'biblioteca') {
                    $m = MktMaterial::buscar((int) $this->request->input('material_id', 0));

                    if ($m === null || !MktMaterial::publicadoValido($m)) {
                        $erro('Escolha um material publicado da biblioteca.');
                    }

                    $serve = $tipo === 'imagem' ? ($m['previa'] !== null || str_starts_with((string) $m['mime'], 'image/')) : $m['mime'] === 'video/mp4';

                    if (!$serve) {
                        $erro($tipo === 'imagem' ? 'Este material não tem imagem para mostrar na TV.' : 'Este material não é um vídeo MP4. Para vídeo do YouTube, use o slide “YouTube / Vimeo”.');
                    }

                    $d['material_id'] = $m['id'];
                    $d['arquivo'] = $d['nome_original'] = $d['mime'] = $d['tamanho'] = null;
                    $novo = true;
                    break;
                }

                $f = $this->request->files['arquivo'] ?? null;
                $enviou = is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

                if (!$enviou) {
                    if ($d['arquivo'] === null) {
                        $erro($tipo === 'imagem' ? 'Escolha a imagem (JPG, PNG ou WEBP).' : 'Escolha o vídeo (MP4).');
                    }

                    break;
                }

                try {
                    if ($tipo === 'imagem') {
                        $arquivo = MktArquivos::salvarImagem($f, 1920);
                        $d['arquivo'] = $arquivo;
                        $d['mime'] = 'image/jpeg';
                        $d['tamanho'] = (int) filesize((string) MktArquivos::caminho($arquivo));
                    } else {
                        $salvo = MktArquivos::salvar($f);

                        if ($salvo['mime'] !== 'video/mp4') {
                            MktArquivos::apagar($salvo['arquivo'], $salvo['previa']);
                            $erro('Para vídeo, envie um arquivo MP4.');
                        }

                        $d['arquivo'] = $salvo['arquivo'];
                        $d['mime'] = 'video/mp4';
                        $d['tamanho'] = $salvo['tamanho'];
                    }
                } catch (\InvalidArgumentException $e) {
                    $erro($e->getMessage());
                }

                $d['nome_original'] = mb_substr(basename(str_replace('\\', '/', (string) $f['name'])), 0, 190);
                $novo = true;
        }

        $d['visual'] = json_encode($this->visualDoForm($atual['visual_dados'] ?? Tv::VISUAL_PADRAO, $erro), JSON_UNESCAPED_SLASHES);

        return [$d, $telas, $novo];
    }

    /**
     * Le o visual do formulario (campos v_*) e grava as imagens novas (fundo e logo).
     * Valida tudo antes de salvar arquivo; se o envio falhar, apaga o que ja salvou.
     */
    private function visualDoForm(array $atual, callable $erro): array
    {
        $in = fn (string $c, mixed $padrao) => $this->request->input('v_' . $c, $padrao);
        $v = [];

        foreach (array_keys(Tv::VISUAL_PADRAO) as $k) {
            $v[$k] = $in($k, Tv::VISUAL_PADRAO[$k]);
        }

        // arquivos: so o servidor decide (o que ja estava salvo continua, se nao trocou)
        $v['fundo_img'] = $atual['fundo_img'];
        $v['logo_img'] = $atual['logo_img'];
        $v['logo_mime'] = $atual['logo_mime'];

        $enviou = fn (string $campo) => is_array($f = $this->request->files[$campo] ?? null) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? $f : null;
        $fundo = $v['fundo'] === 'imagem' ? $enviou('v_fundo_arquivo') : null;
        $logo = $v['logo'] === 'proprio' ? $enviou('v_logo_arquivo') : null;

        if ($v['fundo'] === 'imagem' && $fundo === null && $v['fundo_img'] === null) {
            $erro('Escolha a imagem de fundo (JPG, PNG ou WEBP) ou outro tipo de fundo.');
        }

        if ($v['logo'] === 'proprio' && $logo === null && $v['logo_img'] === null) {
            $erro('Escolha a imagem do logo (PNG com fundo transparente fica melhor) ou outra opção de logo.');
        }

        $novos = [];

        try {
            if ($fundo !== null) {
                $v['fundo_img'] = $novos[] = MktArquivos::salvarImagem($fundo, 1920);
            }

            if ($logo !== null) {
                $l = $this->salvarLogo($logo);
                $v['logo_img'] = $novos[] = $l['arquivo'];
                $v['logo_mime'] = $l['mime'];
            }
        } catch (\InvalidArgumentException $e) {
            MktArquivos::apagar(...$novos);
            $erro($e->getMessage());
        }

        return Tv::visual($v);
    }

    /** Logo: PNG, JPG ou WEBP de ate 5 MB, guardado como veio (mantem a transparencia). @return array{arquivo:string, mime:string} */
    private function salvarLogo(array $f): array
    {
        if ((int) ($f['size'] ?? 0) > 5 * 1048576) {
            throw new \InvalidArgumentException('O logo pode ter até 5 MB.');
        }

        $salvo = MktArquivos::salvar($f);
        MktArquivos::apagar($salvo['previa']);

        if (!in_array($salvo['mime'], Tv::LOGO_MIMES, true)) {
            MktArquivos::apagar($salvo['arquivo']);
            throw new \InvalidArgumentException('Para o logo, use uma imagem PNG, JPG ou WEBP.');
        }

        return ['arquivo' => $salvo['arquivo'], 'mime' => $salvo['mime']];
    }

    // =========================================================================
    // TV (publico, por link secreto)
    // =========================================================================

    /** /tv: a TV mostra um codigo; o marketing digita no painel. */
    public function parear(): void
    {
        $p = Tv::iniciarPareamento();
        $this->semCache();
        header('X-Frame-Options: SAMEORIGIN');
        echo $this->view('tv.parear', ['codigo' => $p['codigo'], 'segredo' => $p['segredo']]);
    }

    public function situacaoPareamento(string $segredo): void
    {
        $this->json(Tv::situacaoPareamento($segredo));
    }

    public function player(string $token): void
    {
        $t = $this->telaPublica($token);
        $this->semCache();
        // o painel mostra a TV ao vivo num quadro da propria pagina
        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: frame-ancestors 'self'");
        echo $this->view('tv.player', ['tela' => $t, 'previa' => $this->request->input('previa') === '1']);
    }

    /** Programacao da TV agora (o player consulta a cada minuto). */
    public function dados(string $token): void
    {
        $t = $this->telaPublica($token);

        if ($this->request->input('previa') !== '1') {
            Tv::marcarVista((int) $t['id']);
        }

        $b = ($this->config['base_path'] ?? '') . '/tv/' . $t['token'];
        $slides = [];
        $ident = Tv::identidade();
        $logoEmpresa = $ident['logo'] !== null ? $b . '/logo?v=' . substr($ident['logo'], 0, 8) : ($this->config['base_path'] ?? '') . '/assets/img/neocable.svg';

        foreach (Tv::playlist((int) $t['id']) as $s) {
            $item = ['id' => 's' . $s['id'], 'tipo' => $s['tipo'], 'titulo' => $s['titulo'], 'texto' => $s['texto'], 'rodape' => $s['rodape'],
                'estilo' => $s['estilo'], 'cor' => $s['cor'], 'duracao' => $s['duracao'], 'visual' => $this->visualParaTv($s, $b, $logoEmpresa)];

            if (in_array($s['tipo'], ['imagem', 'video'], true)) {
                $m = $this->midiaDo($s);

                if ($m === null) {
                    continue;
                }

                $item['midia'] = $b . '/midia/' . $s['id'] . '?v=' . substr(md5($m['arquivo'] . $s['updated_at']), 0, 8);
            } elseif ($s['tipo'] === 'youtube') {
                $embed = MktMaterial::videoEmbutido($s['link']);

                if ($embed === null) {
                    continue;
                }

                $item['embed'] = $embed;
            } elseif ($s['tipo'] === 'indicador') {
                $ind = Tv::indicador($s);

                if ($ind === null) {
                    continue;
                }

                $item['indicador'] = $ind;
            }

            $slides[] = $item;
        }

        $av = $ident['aviso'];
        $visualAviso = Tv::visualPublico(Tv::visual(['logo' => $av['logo'], 'logo_pos' => $av['logo_pos'], 'logo_tam' => $av['logo_tam'],
            'transicao' => $av['transicao'], 'transicao_seg' => $av['transicao_seg']]), null, null, $logoEmpresa);

        foreach (Aviso::naTv() as $a) {
            $slides[] = ['id' => 'a' . $a['id'], 'tipo' => 'aviso', 'nivel' => $a['nivel'], 'titulo' => $a['titulo'], 'texto' => mb_substr((string) $a['mensagem'], 0, 600),
                'rodape' => $av['autor'] ? 'Aviso de ' . $a['autor'] : null, 'duracao' => $av['duracao'], 'visual' => $visualAviso];
        }

        $tela = ['nome' => $t['nome'], 'orientacao' => $t['orientacao'], 'letreiro' => $t['letreiro'], 'relogio' => (bool) $t['mostrar_relogio']];

        $this->json([
            'tela' => $tela,
            'slides' => $slides,
            'versao' => md5((string) json_encode([$tela, $slides])),
            'recarregar' => $t['recarregar_em'],
            'agora' => date('c'),
        ]);
    }

    public function midia(string $token, string $id): void
    {
        $t = $this->telaPublica($token);
        $s = ctype_digit($id) ? Tv::slide((int) $id) : null;

        if ($s === null || !Tv::vaiNaTela($s, (int) $t['id'])) {
            http_response_code(404);
            exit;
        }

        $m = $this->midiaDo($s);

        if ($m === null) {
            http_response_code(404);
            exit;
        }

        $this->enviarMidia($m['arquivo'], $m['mime'], true);
    }

    public function logoTv(string $token): void
    {
        $this->telaPublica($token);
        $this->enviarLogoEmpresa(true);
    }

    public function visualTv(string $token, string $id, string $qual): void
    {
        $t = $this->telaPublica($token);
        $s = ctype_digit($id) ? Tv::slide((int) $id) : null;

        if ($s === null || !Tv::vaiNaTela($s, (int) $t['id'])) {
            http_response_code(404);
            exit;
        }

        $this->enviarVisual($s, $qual, true);
    }

    private function enviarVisual(array $s, string $qual, bool $cache): never
    {
        $v = $s['visual_dados'];

        if ($qual === 'fundo' && $v['fundo_img'] !== null) {
            $this->enviarMidia($v['fundo_img'], 'image/jpeg', $cache);
        }

        if ($qual === 'logo' && $v['logo_img'] !== null) {
            $this->enviarMidia($v['logo_img'], (string) $v['logo_mime'], $cache);
        }

        http_response_code(404);
        exit;
    }

    private function enviarLogoEmpresa(bool $cache): never
    {
        $id = Tv::identidade();

        if ($id['logo'] === null) {
            $this->redirect('/assets/img/neocable.svg');
        }

        $this->enviarMidia($id['logo'], (string) $id['logo_mime'], $cache);
    }

    /** Enderecos das imagens do visual para o player (com versao, para o cache trocar quando o arquivo muda). */
    private function visualParaTv(array $s, string $b, string $logoEmpresa): array
    {
        $v = $s['visual_dados'];
        $ver = static fn (?string $a) => $a === null ? '' : '?v=' . substr($a, 0, 8);

        return Tv::visualPublico($v, $b . '/visual/' . $s['id'] . '/fundo' . $ver($v['fundo_img']), $b . '/visual/' . $s['id'] . '/logo' . $ver($v['logo_img']), $logoEmpresa);
    }

    // =========================================================================

    /** @return array{arquivo:string, mime:string}|null */
    private function midiaDo(array $s): ?array
    {
        if ($s['arquivo'] !== null && $s['mime'] !== null) {
            return ['arquivo' => (string) $s['arquivo'], 'mime' => (string) $s['mime']];
        }

        if ($s['material_id'] === null) {
            return null;
        }

        $m = MktMaterial::buscar($s['material_id']);

        if ($m === null || !MktMaterial::publicadoValido($m)) {
            return null;
        }

        if ($s['tipo'] === 'imagem') {
            if ($m['previa'] !== null) {
                return ['arquivo' => (string) $m['previa'], 'mime' => 'image/jpeg'];
            }

            return str_starts_with((string) $m['mime'], 'image/') && $m['arquivo'] !== null ? ['arquivo' => (string) $m['arquivo'], 'mime' => (string) $m['mime']] : null;
        }

        return $m['mime'] === 'video/mp4' && $m['arquivo'] !== null ? ['arquivo' => (string) $m['arquivo'], 'mime' => 'video/mp4'] : null;
    }

    /** Imagem ou MP4, com suporte a Range (o video da TV pula/recomeca sem baixar tudo de novo). */
    private function enviarMidia(string $arquivo, string $mime, bool $cache): never
    {
        $caminho = MktArquivos::caminho($arquivo);

        if ($caminho === null || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'video/mp4'], true)) {
            http_response_code(404);
            exit;
        }

        $tamanho = (int) filesize($caminho);
        $ini = 0;
        $fim = $tamanho - 1;
        $range = (string) ($this->request->server['HTTP_RANGE'] ?? '');

        header('Content-Type: ' . $mime);
        header('Accept-Ranges: bytes');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; sandbox");
        header('Cache-Control: ' . ($cache ? 'private, max-age=86400' : 'private, max-age=300'));

        if ($range !== '' && preg_match('/^bytes=(\d*)-(\d*)$/', $range, $r) && ($r[1] !== '' || $r[2] !== '')) {
            if ($r[1] === '') {
                $ini = max(0, $tamanho - (int) $r[2]);
            } else {
                $ini = (int) $r[1];
                $fim = $r[2] === '' ? $fim : min($fim, (int) $r[2]);
            }

            if ($ini > $fim || $ini >= $tamanho) {
                http_response_code(416);
                header('Content-Range: bytes */' . $tamanho);
                exit;
            }

            http_response_code(206);
            header('Content-Range: bytes ' . $ini . '-' . $fim . '/' . $tamanho);
        }

        $falta = $fim - $ini + 1;
        header('Content-Length: ' . $falta);

        if (($this->request->method ?? 'GET') === 'HEAD') {
            exit;
        }

        $h = fopen($caminho, 'rb');
        fseek($h, $ini);

        while ($falta > 0 && !feof($h)) {
            $bloco = (string) fread($h, min(1048576, $falta));
            $falta -= strlen($bloco);
            echo $bloco;
            flush();
        }

        fclose($h);
        exit;
    }

    private function tela(string $id): array
    {
        $t = ctype_digit($id) ? Tv::tela((int) $id) : null;

        if ($t === null) {
            Router::erro(404, 'TV não encontrada', 'Esta TV não existe mais.', $this->config);
        }

        return $t;
    }

    private function slide(string $id): array
    {
        $s = ctype_digit($id) ? Tv::slide((int) $id) : null;

        if ($s === null) {
            Router::erro(404, 'Slide não encontrado', 'Este slide não existe mais.', $this->config);
        }

        return $s;
    }

    private function telaPublica(string $token): array
    {
        $t = Tv::telaPorToken($token);

        if ($t === null) {
            http_response_code(404);
            $this->semCache();
            header('X-Frame-Options: SAMEORIGIN');
            echo $this->view('tv.parear', ['codigo' => null, 'segredo' => null]);
            exit;
        }

        return $t;
    }

    private function querJson(): bool
    {
        return str_contains((string) ($this->request->server['HTTP_ACCEPT'] ?? ''), 'application/json');
    }

    private function json(array $dados): never
    {
        $this->semCache();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    private function semCache(): void
    {
        header('Cache-Control: no-store');
    }

    private function hora(string $v): ?string
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v . ':00' : null;
    }

    private function dataHora(string $valor): ?string
    {
        if ($valor === '') {
            return null;
        }

        $d = \DateTime::createFromFormat('!Y-m-d\TH:i', $valor);

        return $d === false || (int) $d->format('Y') < 2000 ? null : $d->format('Y-m-d H:i:00');
    }
}
