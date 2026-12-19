<?php

declare(strict_types=1);

namespace GaragePro\Utils;

/**
 * Html — centrale escaping voor mail-/HTML-templates.
 * Eén plek, altijd ENT_QUOTES + UTF-8, null-veilig.
 */
class Html
{
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}
