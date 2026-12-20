<?php

declare(strict_types=1);

namespace Neo\Core;

use Neo\Models\Usuario;

/** Foto do usuario (public/uploads/avatars) ou as iniciais, quando nao ha foto. */
final class Avatar
{
    public const PASTA = 'uploads/avatars';

    public static function valido(?string $arquivo): bool
    {
        return $arquivo !== null && (bool) preg_match('/^[a-f0-9]{24}\.jpg$/', $arquivo);
    }

    public static function url(string $base, ?string $arquivo): ?string
    {
        return self::valido($arquivo) ? $base . '/' . self::PASTA . '/' . $arquivo : null;
    }

    public static function html(string $base, string $nome, ?string $arquivo, string $classe = 'avatar'): string
    {
        $url = self::url($base, $arquivo);

        if ($url !== null) {
            return '<span class="' . View::e($classe) . ' com-foto" aria-hidden="true"><img src="' . View::e($url) . '" alt="" loading="lazy" decoding="async"></span>';
        }

        return '<span class="' . View::e($classe) . '" aria-hidden="true">' . View::e(Usuario::iniciais($nome)) . '</span>';
    }
}
