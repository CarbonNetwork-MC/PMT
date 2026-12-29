<?php

namespace App\Helpers;

use Illuminate\Support\HtmlString;

class SafeHtml
{
    /**
     * Escape everything except plain <b> and <br> tags, the only markup used in the language files.
     * Text that is already escaped is not escaped again. Not suited for use inside HTML attributes.
     */
    public static function format(?string $html): HtmlString {
        return new HtmlString(preg_replace('~&lt;(/?b|br ?/?)&gt;~i', '<$1>', e($html ?? '', false)));
    }
}
