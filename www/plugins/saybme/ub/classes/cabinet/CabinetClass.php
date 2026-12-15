<?php namespace Saybme\Ub\Classes\Cabinet;

use Saybme\Ub\Models\Prpage;
use Cms\Classes\Theme;
use Log;

class CabinetClass {    

    // Вложенные ресурсы
    public static function getPageChildrens($id = null, $depth = null){
        if(!$id) return $id;

        $page = Prpage::find($id);
        if(!$page) return null;        

        return $page->children;
    }

    // Перебор опций
    static public function getFormOptions($data = null){
        if(!$data) return;
        
        $rows = array();
        foreach($data as $item){
            $rows[$item->code] = $item;
        }

        return $rows;
    }

    /**
     * Поля формы из админки, которых нет в Twig-шаблоне (не выводятся / не валидируются в UI).
     *
     * @param object|null $form Ubform
     * @param string $tpl partial path, e.g. cabinetforms/form_9
     * @return list<object>
     */
    public static function getUnusedFormInputs($form, string $tpl): array
    {
        if (!$form || empty($form->inputs)) {
            return [];
        }

        $theme = Theme::getActiveTheme();
        if (!$theme) {
            return [];
        }

        $partialsDir = $theme->getPath() . '/partials';
        $path = $partialsDir . '/' . $tpl . '.htm';
        $html = is_file($path) ? (string) file_get_contents($path) : '';

        // AJAX-блоки той же формы (formsajax/form_{id}_*.htm)
        if (preg_match('/form_(\d+)$/', $tpl, $tm)) {
            $formId = $tm[1];
            foreach (glob($partialsDir . '/formsajax/form_' . $formId . '_*.htm') ?: [] as $ajaxPath) {
                $html .= "\n" . (string) file_get_contents($ajaxPath);
            }
        }

        preg_match_all('/\b((?:ub|in_)[a-f0-9]{32})\b/i', $html, $m);
        $used = array_fill_keys(array_map('strtolower', $m[1] ?? []), true);

        $unused = [];
        foreach ($form->inputs as $input) {
            // только поля с валидацией (как в AppClass::validForm)
            $hasRules = (bool) $input->is_required || trim((string) ($input->app_rules ?? '')) !== '';
            if (!$hasRules) {
                continue;
            }
            $code = strtolower((string) $input->code);
            if ($code === '' || ($html !== '' && isset($used[$code]))) {
                continue;
            }
            $unused[] = $input;
        }

        return $unused;
    }

}