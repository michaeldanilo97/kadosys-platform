<?php

declare(strict_types=1);

namespace Neo\Core;

use XMLReader;
use ZipArchive;

/**
 * Leitura de planilhas XLSX e CSV sem bibliotecas externas.
 *
 * Os valores chegam como TEXTO exatamente como estao no arquivo (numeros
 * do XLSX no formato bruto, ex. "2.9557725044225203"), sem conversao
 * para float, para nao introduzir arredondamento.
 */
final class Planilha
{
    /**
     * @return array{abas: array<int, string>, aba: string, linhas: array<int, array<int, string>>, numericas: array<int, array<int, bool>>, data1904: bool}
     * Linhas indexadas a partir de 1 (numero da linha no arquivo).
     * numericas: celulas que no XLSX sao numero (ou data, que o Excel guarda
     * como numero de serie) - linha => coluna => true. CSV: sempre vazio.
     */
    public static function ler(string $caminho, string $nomeOriginal, ?string $abaPreferida = null): array
    {
        $extensao = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));

        return match ($extensao) {
            'xlsx' => self::lerXlsx($caminho, $abaPreferida),
            'csv', 'txt' => ['abas' => ['CSV'], 'aba' => 'CSV', 'linhas' => self::lerCsv($caminho), 'numericas' => [], 'data1904' => false],
            default => throw new \InvalidArgumentException('Formato não aceito: envie um arquivo .xlsx ou .csv.'),
        };
    }

    /** @return array<int, array<int, string>> */
    public static function lerCsv(string $caminho): array
    {
        $conteudo = (string) file_get_contents($caminho);

        if (str_starts_with($conteudo, "\xEF\xBB\xBF")) {
            $conteudo = substr($conteudo, 3);
        }

        if (!mb_check_encoding($conteudo, 'UTF-8')) {
            $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'Windows-1252');
        }

        $primeira = strtok($conteudo, "\n") ?: '';
        $separador = substr_count($primeira, ';') >= substr_count($primeira, ',') ? ';' : ',';

        $fluxo = fopen('php://temp', 'r+');
        fwrite($fluxo, $conteudo);
        rewind($fluxo);

        $linhas = [];
        $numero = 0;

        while (($campos = fgetcsv($fluxo, 0, $separador, '"', '')) !== false) {
            $numero++;
            $linhas[$numero] = array_map(static fn ($v) => trim((string) $v), $campos);
        }

        fclose($fluxo);

        return $linhas;
    }

    /** @return array{abas: array<int, string>, aba: string, linhas: array<int, array<int, string>>, numericas: array<int, array<int, bool>>, data1904: bool} */
    private static function lerXlsx(string $caminho, ?string $abaPreferida): array
    {
        $zip = new ZipArchive();

        if ($zip->open($caminho) !== true) {
            throw new \InvalidArgumentException('Não foi possível abrir o arquivo Excel (.xlsx). Confira se ele não está corrompido.');
        }

        try {
            $abas = self::abasXlsx($zip);

            if ($abas === []) {
                throw new \InvalidArgumentException('O arquivo Excel não tem nenhuma aba.');
            }

            $nomes = array_keys($abas);
            $aba = $abaPreferida !== null && isset($abas[$abaPreferida]) ? $abaPreferida : $nomes[0];
            $xml = $zip->getFromName($abas[$aba]);

            if ($xml === false) {
                throw new \InvalidArgumentException('Não foi possível ler a aba "' . $aba . '".');
            }

            $numericas = [];
            $linhas = self::linhasDaAba($xml, self::textosCompartilhados($zip), $numericas);
            $workbook = (string) $zip->getFromName('xl/workbook.xml');
            $data1904 = (bool) preg_match('/<(?:\w+:)?workbookPr\b[^>]*\bdate1904="(?:1|true)"/', $workbook);

            return ['abas' => $nomes, 'aba' => $aba, 'linhas' => $linhas, 'numericas' => $numericas, 'data1904' => $data1904];
        } finally {
            $zip->close();
        }
    }

    /** @return array<string, string> nome da aba => caminho do XML no zip */
    private static function abasXlsx(ZipArchive $zip): array
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbook === false || $rels === false) {
            return [];
        }

        $alvos = [];
        $r = simplexml_load_string($rels);

        foreach ($r->Relationship as $rel) {
            $alvo = (string) $rel['Target'];
            $alvo = str_starts_with($alvo, '/') ? ltrim($alvo, '/') : 'xl/' . $alvo;
            $alvos[(string) $rel['Id']] = $alvo;
        }

        $abas = [];
        $w = simplexml_load_string($workbook);
        $w->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        foreach ($w->xpath('//m:sheets/m:sheet') ?: [] as $sheet) {
            $id = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];

            if (isset($alvos[$id])) {
                $abas[(string) $sheet['name']] = $alvos[$id];
            }
        }

        return $abas;
    }

    /** @return array<int, string> */
    private static function textosCompartilhados(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');

        if ($xml === false) {
            return [];
        }

        $textos = [];
        $leitor = new XMLReader();
        $leitor->XML($xml);

        // Avanca ate o primeiro <si> e percorre os irmaos com next().
        while ($leitor->read() && !($leitor->nodeType === XMLReader::ELEMENT && $leitor->localName === 'si')) {
        }

        while ($leitor->nodeType === XMLReader::ELEMENT && $leitor->localName === 'si') {
            $no = simplexml_load_string($leitor->readOuterXml());
            // Junta os trechos <t> (texto com formatacao mista em <r>), ignora fonetica <rPh>.
            $partes = [];

            foreach ($no->children() as $filho) {
                if ($filho->getName() === 't') {
                    $partes[] = (string) $filho;
                } elseif ($filho->getName() === 'r') {
                    $partes[] = (string) $filho->t;
                }
            }

            $textos[] = implode('', $partes);

            if (!$leitor->next('si')) {
                break;
            }
        }

        return $textos;
    }

    /** @return array<int, array<int, string>> */
    private static function linhasDaAba(string $xml, array $compartilhados, array &$numericas = []): array
    {
        $linhas = [];
        $leitor = new XMLReader();
        $leitor->XML($xml);

        while ($leitor->read()) {
            if ($leitor->nodeType !== XMLReader::ELEMENT || $leitor->localName !== 'c') {
                continue;
            }

            $ref = (string) $leitor->getAttribute('r');
            $tipo = (string) $leitor->getAttribute('t');
            $no = simplexml_load_string($leitor->readOuterXml());

            if (!preg_match('/^([A-Z]+)(\d+)$/', $ref, $m)) {
                continue;
            }

            $valor = match ($tipo) {
                's' => $compartilhados[(int) $no->v] ?? '',
                'inlineStr' => (string) $no->is->t,
                'b' => ((string) $no->v) === '1' ? 'VERDADEIRO' : 'FALSO',
                default => (string) $no->v, // n, str, e (erro: "#REF!" etc.)
            };

            $linhas[(int) $m[2]][self::coluna($m[1])] = trim($valor);

            if (($tipo === '' || $tipo === 'n') && trim($valor) !== '') {
                $numericas[(int) $m[2]][self::coluna($m[1])] = true;
            }
        }

        // Preenche colunas vazias (celulas ausentes no XML).
        foreach ($linhas as $n => $celulas) {
            $max = max(array_keys($celulas));
            $completa = [];

            for ($i = 0; $i <= $max; $i++) {
                $completa[$i] = $celulas[$i] ?? '';
            }

            $linhas[$n] = $completa;
        }

        ksort($linhas);

        return $linhas;
    }

    private static function coluna(string $letras): int
    {
        $n = 0;

        foreach (str_split($letras) as $l) {
            $n = $n * 26 + (ord($l) - 64);
        }

        return $n - 1;
    }

    /** Nome de coluna para comparacao: sem acento, minusculo, espacos unicos. */
    public static function normalizarCabecalho(string $nome): string
    {
        $nome = trim(preg_replace('/\s+/u', ' ', $nome) ?? '');
        $sem = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome);

        return mb_strtolower($sem !== false ? $sem : $nome);
    }
}
