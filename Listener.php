<?php namespace Hampel\TrendingContentApi;

class Listener
{
    /**
     * Declares this add-on's secrets to Hampel/AdminApi, so that its settings can be reported
     * rather than withheld. It has none, and the empty entry is the declaration.
     *
     * No dependency on that add-on is created or wanted: a code event no installed add-on defines
     * is never fired.
     *
     * @param array<string, mixed> $declarations keyed by add-on id
     *
     * @return void
     */
    public static function adminApiRedaction(array &$declarations)
    {
        $declarations['Hampel/TrendingContentApi'] = [];
    }
}
