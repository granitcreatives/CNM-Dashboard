<?php
/**
 * REWIRE Slice 7 shared client helper (partial).
 * Enqueues externalized `assets/js/rewire-widgets.js` (routed through AssetManifest::url()).
 */
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rewire-widgets.js', 'cnm-rewire-widgets');
}
