<?php

declare(strict_types=1);

namespace Alelupi;

final class View
{
    public static function render(string $view, array $dados): void
    {
        $conteudo = self::parcial($view, $dados);
        echo self::parcial('layout', $dados + ['conteudo' => $conteudo]);
    }

    public static function parcial(string $view, array $dados = []): string
    {
        $arquivo = App::raiz('resources/views/' . $view . '.php');
        extract($dados, EXTR_SKIP);
        ob_start();
        require $arquivo;

        return (string) ob_get_clean();
    }
}
