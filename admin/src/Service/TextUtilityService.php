<?php

namespace CB\Component\Contentbuilderng\Administrator\Service;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;

class TextUtilityService
{
    /** @param mixed $string */
    public function stringURLUnicodeSlug($string): string
    {
        $str = preg_replace('/\xE3\x80\x80/', ' ', CastHelper::toString($string));
        $str = str_replace('-', ' ', (string) $str);
        $str = preg_replace('#[:\#\*"@+=;!&\.%()\]\/\'\\\\|\[]#', "\x20", (string) $str);
        $str = str_replace('?', '', (string) $str);
        $str = trim(strtolower((string) $str));
        $str = preg_replace('#\x20+#', '-', $str);

        return (string) $str;
    }

    /** @param mixed $string */
    public function allhtmlspecialchars($string): string
    {
        return $this->cleanString(htmlspecialchars(CastHelper::toString($string), ENT_QUOTES, 'UTF-8'));
    }

    /** @param mixed $string */
    public function cleanString($string): string
    {
        return str_replace(
            ['[', ']', '{', '}', '(', ')', '|'],
            ['&#91;', '&#93;', '&#123;', '&#125;', '&#40;', '&#41;', '&#124;'],
            CastHelper::toString($string)
        );
    }
}
