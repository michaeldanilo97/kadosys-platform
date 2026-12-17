<?php
/**
 * Funcoes de apoio das telas de BI (definidas como closures no escopo da view).
 * @var array $f @var array $periodo
 */
use Neo\Core\Formato;
use Neo\Models\Indicadores;

$base_ = $config['base_path'] ?? '';
$paramsAtuais = array_filter([
    'ano' => $periodo['ano'] === 'todos' ? 'todos' : $periodo['ano'],
    'mes' => $periodo['mes'],
    'de' => $periodo['ano'] === '' ? $f['de'] : '',
    'ate' => $periodo['ano'] === '' ? $f['ate'] : '',
    'cliente' => $f['cliente'], 'grupo' => $f['grupo'], 'uf' => $f['uf'], 'regiao' => $f['regiao'],
    'produto' => $f['produto'], 'familia' => $f['familia'], 'vendedor' => $f['vendedor'],
], static fn ($v) => $v !== '' && $v !== null);
$linkBi = static fn (string $url, array $mudar = []): string => $base_ . $url . '?' . http_build_query(array_filter($mudar + $paramsAtuais, static fn ($v) => $v !== '' && $v !== null));
$pctHtml = static function (?string $v, bool $sinal = true): string {
    if ($v === null) {
        return '—';
    }

    $classe = str_starts_with($v, '-') ? 'pct-abaixo' : ((float) $v > 0 ? 'pct-acima' : '');

    return '<span class="' . $classe . '">' . ($sinal && (float) $v > 0 ? '+' : '') . Formato::valor($v) . '%</span>';
};
$varHtml = static function (?string $atual, ?string $anterior, string $texto = 'vs ano anterior') use ($pctHtml): string {
    if ($anterior === null || (float) $anterior == 0.0) {
        return '<small>sem movimento no ano anterior</small>';
    }

    return '<small>' . $pctHtml(Indicadores::variacao($atual ?? '0', $anterior)) . ' ' . $texto . '</small>';
};
$volume = static function (?string $mt, ?string $kg): string {
    $partes = [];

    if ($mt !== null) {
        $partes[] = Formato::valor($mt, 0) . ' m';
    }

    if ($kg !== null) {
        $partes[] = Formato::valor($kg, 0) . ' kg';
    }

    return $partes === [] ? '—' : implode(' · ', $partes);
};
$reais = static fn (?string $v): string => $v === null ? '—' : 'R$ ' . Formato::valor($v);
