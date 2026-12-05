<?php
// Renders numbered pagination: « Prev  1  2  …  9  Next »
// $urlFor receives a page number and returns that page's link (same links the system already used).
if (!function_exists('renderPagination')) {
    function renderPagination(int $page, int $pages, callable $urlFor): string
    {
        $pages = max(1, $pages);
        $page = min(max(1, $page), $pages);

        // Always show first, last, and the pages next to the current one.
        $numbers = [1, $pages];
        for ($i = $page - 1; $i <= $page + 1; $i++) {
            if ($i >= 1 && $i <= $pages) {
                $numbers[] = $i;
            }
        }
        $numbers = array_values(array_unique($numbers));
        sort($numbers);

        $link = static function (int $target, string $label, string $class, string $aria = '') use ($urlFor): string {
            $ariaAttr = $aria !== '' ? ' aria-label="' . htmlspecialchars($aria, ENT_QUOTES, 'UTF-8') . '"' : '';
            return '<a class="' . $class . '" href="' . htmlspecialchars($urlFor($target), ENT_QUOTES, 'UTF-8') . '"' . $ariaAttr . '>' . $label . '</a>';
        };

        $html = '<nav class="pager" aria-label="Pagination">';

        $html .= $page > 1
            ? $link($page - 1, '&laquo; Prev', 'pager-step pager-prev', 'Previous page')
            : '<span class="pager-step pager-prev is-disabled" aria-disabled="true">&laquo; Prev</span>';

        $previous = 0;
        foreach ($numbers as $number) {
            if ($previous && $number - $previous > 1) {
                $html .= '<span class="pager-gap" aria-hidden="true">&hellip;</span>';
            }
            $html .= $number === $page
                ? '<span class="pager-num is-current" aria-current="page">' . $number . '</span>'
                : $link($number, (string) $number, 'pager-num', 'Page ' . $number);
            $previous = $number;
        }

        $html .= $page < $pages
            ? $link($page + 1, 'Next &raquo;', 'pager-step pager-next', 'Next page')
            : '<span class="pager-step pager-next is-disabled" aria-disabled="true">Next &raquo;</span>';

        return $html . '</nav>';
    }
}
