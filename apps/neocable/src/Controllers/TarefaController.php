<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Router;
use Neo\Models\Lembrete;
use Neo\Models\LogOperacao;
use Neo\Models\Tarefa;
use Neo\Models\Usuario;

/** Tarefas da equipe: lista, criacao, detalhe, comentarios, anexos e lembretes. */
final class TarefaController extends Controller
{
    public function index(): void
    {
        $usuario = $this->usuario();
        $quem = (string) $this->request->input('quem', 'minhas');
        $quem = in_array($quem, ['minhas', 'criadas', 'todas'], true) ? $quem : 'minhas';
        $situacao = (string) $this->request->input('situacao', 'abertas');
        $situacao = in_array($situacao, ['abertas', 'concluidas', 'todas'], true) ? $situacao : 'abertas';
        $busca = trim((string) $this->request->input('busca', ''));

        $this->pagina('equipe.tarefas', 'Tarefas', 'tarefas', [
            'tarefas' => Tarefa::lista($usuario, $quem, $situacao, mb_substr($busca, 0, 80)),
            'quem' => $quem,
            'situacao' => $situacao,
            'busca' => $busca,
            'equipe' => Usuario::equipe(),
            'form' => $this->dadosDevolvidos() ?: $this->rascunho(),
        ]);
    }

    /** "Transformar em tarefa" (bate-papo): abre o formulario ja preenchido. */
    private function rascunho(): array
    {
        if ($this->request->input('nova') !== '1') {
            return [];
        }

        $texto = static fn ($v, int $max) => mb_substr(trim(is_string($v) ? $v : ''), 0, $max);

        return array_filter([
            'titulo' => $texto($this->request->input('titulo'), 150),
            'descricao' => $texto($this->request->input('descricao'), 4000),
            'responsavel_id' => (string) (int) $this->request->input('responsavel_id', 0) ?: null,
        ], static fn ($v) => $v !== null && $v !== '' && $v !== '0') ?: ['titulo' => ''];
    }

    public function criar(): void
    {
        $usuario = $this->usuario();
        $d = $this->dados('/equipe/tarefas', $usuario->id);
        $lembrete = $this->dataHora((string) $this->request->input('lembrete', ''), 'lembrete', '/equipe/tarefas');
        $id = Tarefa::criar($d, $usuario->id, $lembrete);
        $erros = $this->salvarAnexos($id, $usuario->id);
        LogOperacao::registrar($usuario->id, 'tarefa_criada', '#' . $id, ['responsavel' => $d['responsavel_id']], $this->ip());
        $this->sucesso('Tarefa criada' . ($d['responsavel_id'] !== $usuario->id ? ' e enviada para o responsável' : '') . '.');

        if ($erros !== []) {
            $this->falha(implode(' ', $erros));
        }

        $this->redirect('/equipe/tarefas/' . $id);
    }

    public function ver(string $id): void
    {
        $usuario = $this->usuario();
        $t = $this->tarefa($id, $usuario);

        $this->pagina('equipe.tarefa', 'Tarefa', 'tarefas', [
            't' => $t,
            'comentarios' => Tarefa::comentarios((int) $t['id']),
            'anexos' => Tarefa::anexos((int) $t['id']),
            'podeEditar' => Tarefa::podeEditar($t, $usuario),
            'equipe' => Usuario::equipe(),
            'form' => $this->dadosDevolvidos(),
        ]);
    }

    public function atualizar(string $id): void
    {
        $usuario = $this->usuario();
        $t = $this->tarefa($id, $usuario);
        $voltar = '/equipe/tarefas/' . $t['id'];

        if (!Tarefa::podeEditar($t, $usuario)) {
            $this->voltarComErro('Só quem criou a tarefa (ou o gestor) pode editá-la.', $voltar);
        }

        Tarefa::atualizar((int) $t['id'], $this->dados($voltar, $usuario->id));
        LogOperacao::registrar($usuario->id, 'tarefa_editada', '#' . $t['id'], [], $this->ip());
        $this->sucesso('Tarefa atualizada.');
        $this->redirect($voltar);
    }

    public function situacao(string $id): void
    {
        $usuario = $this->usuario();
        $t = $this->tarefa($id, $usuario);
        $nova = (string) $this->request->input('situacao', '');

        if (!isset(Tarefa::SITUACOES[$nova])) {
            $this->voltarComErro('Situação inválida.', '/equipe/tarefas/' . $t['id']);
        }

        Tarefa::mudarSituacao((int) $t['id'], $nova);
        Tarefa::comentar((int) $t['id'], $usuario->id, '— mudou a situação para "' . Tarefa::SITUACOES[$nova] . '".');
        $this->sucesso('Situação: ' . Tarefa::SITUACOES[$nova] . '.');
        $voltar = (string) $this->request->input('voltar', '');
        $this->redirect($voltar === 'lista' ? '/equipe/tarefas' : '/equipe/tarefas/' . $t['id']);
    }

    public function comentar(string $id): void
    {
        $usuario = $this->usuario();
        $t = $this->tarefa($id, $usuario);
        $texto = trim((string) $this->request->input('texto', ''));
        $erros = $this->salvarAnexos((int) $t['id'], $usuario->id);

        if ($texto !== '') {
            Tarefa::comentar((int) $t['id'], $usuario->id, mb_substr($texto, 0, 4000));
        }

        if ($erros !== []) {
            $this->falha(implode(' ', $erros));
        }

        $this->redirect('/equipe/tarefas/' . $t['id'] . '#conversa');
    }

    public function lembrete(string $id): void
    {
        $usuario = $this->usuario();
        $t = $this->tarefa($id, $usuario);
        $voltar = '/equipe/tarefas/' . $t['id'];
        $quando = $this->dataHora((string) $this->request->input('quando', ''), 'lembrete', $voltar);

        if ($quando === null) {
            $this->voltarComErro('Escolha a data e a hora do lembrete.', $voltar);
        }

        Lembrete::criar($usuario->id, 'Tarefa: ' . $t['titulo'], $quando, null, (int) $t['id']);
        $this->sucesso('Lembrete criado para ' . date('d/m/Y \à\s H:i', (int) strtotime($quando)) . '. Ele aparece no seu calendário.');
        $this->redirect($voltar);
    }

    public function baixar(string $id, string $anexoId): void
    {
        $t = $this->tarefa($id, $this->usuario());
        $a = ctype_digit($anexoId) ? Tarefa::anexo((int) $t['id'], (int) $anexoId) : null;
        $caminho = $a !== null && preg_match('/^[a-f0-9]{32}$/', (string) $a['arquivo']) ? Tarefa::pasta() . '/' . $a['arquivo'] : null;

        if ($caminho === null || !is_file($caminho)) {
            Router::erro(404, 'Anexo não encontrado', 'O arquivo não existe mais.', $this->config);
        }

        $imagem = in_array($a['mime'], ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
        $inline = $imagem && $this->request->input('ver') === '1';
        $nome = str_replace(['"', '\\', "\r", "\n"], '', (string) $a['nome_original']);

        header('Content-Type: ' . ($inline ? $a['mime'] : 'application/octet-stream'));
        header('Content-Length: ' . filesize($caminho));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^\x20-\x7E]/', '_', $nome) . '"; filename*=UTF-8\'\'' . rawurlencode($nome));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; sandbox");
        header('Cache-Control: private, no-store');
        readfile($caminho);
        exit;
    }

    public function excluirAnexo(string $id, string $anexoId): void
    {
        $usuario = $this->usuario();
        $t = $this->tarefa($id, $usuario);
        $a = ctype_digit($anexoId) ? Tarefa::anexo((int) $t['id'], (int) $anexoId) : null;

        if ($a !== null && (Tarefa::podeEditar($t, $usuario) || (int) $a['enviado_por'] === $usuario->id)) {
            Tarefa::removerAnexo((int) $a['id']);
            $this->apagarArquivo((string) $a['arquivo']);
            $this->sucesso('Anexo removido.');
        }

        $this->redirect('/equipe/tarefas/' . $t['id']);
    }

    public function excluir(string $id): void
    {
        $usuario = $this->usuario();
        $t = $this->tarefa($id, $usuario);

        if (!Tarefa::podeEditar($t, $usuario)) {
            $this->voltarComErro('Só quem criou a tarefa (ou o gestor) pode excluí-la.', '/equipe/tarefas/' . $t['id']);
        }

        foreach (Tarefa::excluir((int) $t['id']) as $arquivo) {
            $this->apagarArquivo((string) $arquivo);
        }

        LogOperacao::registrar($usuario->id, 'tarefa_excluida', '#' . $t['id'], ['titulo' => $t['titulo']], $this->ip());
        $this->sucesso('Tarefa excluída.');
        $this->redirect('/equipe/tarefas');
    }

    private function tarefa(string $id, Usuario $usuario): array
    {
        $t = ctype_digit($id) ? Tarefa::buscar((int) $id) : null;

        if ($t === null || !Tarefa::podeVer($t, $usuario)) {
            Router::erro(404, 'Tarefa não encontrada', 'A tarefa não existe ou não é sua.', $this->config);
        }

        return $t;
    }

    /** @return array{titulo:string, descricao:?string, responsavel_id:int, prazo:?string, prioridade:string} */
    private function dados(string $voltar, int $usuarioId): array
    {
        $entrada = static fn ($v) => is_string($v) ? trim($v) : '';
        $form = [
            'titulo' => $entrada($this->request->input('titulo')),
            'descricao' => $entrada($this->request->input('descricao')),
            'responsavel_id' => $entrada($this->request->input('responsavel_id')),
            'prazo' => $entrada($this->request->input('prazo')),
            'prioridade' => $entrada($this->request->input('prioridade')),
            'lembrete' => $entrada($this->request->input('lembrete')),
        ];

        if ($form['titulo'] === '' || mb_strlen($form['titulo']) > 160) {
            $this->voltarComErro('Informe o título da tarefa (até 160 caracteres).', $voltar, $form);
        }

        $responsavel = ctype_digit($form['responsavel_id']) ? Usuario::find((int) $form['responsavel_id']) : Usuario::find($usuarioId);

        if ($responsavel === null || !$responsavel->ativo) {
            $this->voltarComErro('Escolha um responsável ativo.', $voltar, $form);
        }

        return [
            'titulo' => $form['titulo'],
            'descricao' => $form['descricao'] === '' ? null : mb_substr($form['descricao'], 0, 10000),
            'responsavel_id' => $responsavel->id,
            'prazo' => $this->dataHora($form['prazo'], 'prazo', $voltar, $form),
            'prioridade' => isset(Tarefa::PRIORIDADES[$form['prioridade']]) ? $form['prioridade'] : 'normal',
        ];
    }

    /** "2026-12-21T14:30" (datetime-local) -> "2026-12-21 14:30:00"; vazio -> null. */
    private function dataHora(string $valor, string $campo, string $voltar, array $form = []): ?string
    {
        if ($valor === '') {
            return null;
        }

        $d = \DateTime::createFromFormat('!Y-m-d\TH:i', $valor) ?: \DateTime::createFromFormat('!Y-m-d', $valor);

        if ($d === false || (int) $d->format('Y') < 2000 || (int) $d->format('Y') > 2100) {
            $this->voltarComErro('Data inválida no campo ' . $campo . '.', $voltar, $form);
        }

        return $d->format('Y-m-d H:i:00');
    }

    /** Anexos do campo anexos[] (varios). @return array<int, string> mensagens de erro */
    private function salvarAnexos(int $tarefaId, int $usuarioId): array
    {
        $f = $this->request->files['anexos'] ?? null;

        if (!is_array($f) || !is_array($f['name'] ?? null)) {
            return [];
        }

        $erros = [];
        $pasta = Tarefa::pasta();

        if (!is_dir($pasta)) {
            mkdir($pasta, 0750, true);
            file_put_contents($pasta . '/.htaccess', "Require all denied\n");
        }

        foreach (array_keys($f['name']) as $i) {
            if (count($erros) > 10 || ($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $nome = mb_substr(basename(str_replace('\\', '/', (string) $f['name'][$i])), 0, 200);
            $ext = mb_strtolower(pathinfo($nome, PATHINFO_EXTENSION));

            if (in_array($f['error'][$i], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) $f['size'][$i] > Tarefa::ANEXO_MAXIMO) {
                $erros[] = '"' . $nome . '" passou do limite (' . intdiv(Tarefa::ANEXO_MAXIMO, 1048576) . ' MB' . (ini_get('upload_max_filesize') ? ', servidor: ' . ini_get('upload_max_filesize') : '') . ').';
                continue;
            }

            if ($f['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'][$i])) {
                $erros[] = 'O envio de "' . $nome . '" falhou.';
                continue;
            }

            if (!in_array($ext, Tarefa::EXTENSOES, true)) {
                $erros[] = '"' . $nome . '": tipo de arquivo não aceito.';
                continue;
            }

            $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) $f['tmp_name'][$i]);
            $arquivo = bin2hex(random_bytes(16));

            if (!move_uploaded_file((string) $f['tmp_name'][$i], $pasta . '/' . $arquivo)) {
                $erros[] = 'Não foi possível salvar "' . $nome . '".';
                continue;
            }

            Tarefa::adicionarAnexo($tarefaId, $nome, $arquivo, (int) $f['size'][$i], mb_substr($mime, 0, 120), $usuarioId);
        }

        return $erros;
    }

    private function apagarArquivo(string $arquivo): void
    {
        if (preg_match('/^[a-f0-9]{32}$/', $arquivo)) {
            @unlink(Tarefa::pasta() . '/' . $arquivo);
        }
    }
}
