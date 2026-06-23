<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Backend\FormEngine;

use TYPO3\CMS\Backend\Form\Element\AbstractFormElement;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Renders the reading-time minutes field with a "recalculate" button next to it.
 *
 * The button calls the backend AJAX route, which fires an internal frontend
 * subrequest and returns the freshly calculated value — without saving the
 * whole form. When the manual flag is set, the JavaScript asks for explicit
 * confirmation before applying the suggested value.
 */
final class RecalculateButtonElement extends AbstractFormElement
{
    public function render(): array
    {
        $result = $this->initializeResultArray();

        $parameterArray = $this->data['parameterArray'];
        $itemName = (string)$parameterArray['itemFormElName'];
        $itemValue = (int)($parameterArray['itemFormElValue'] ?? 0);

        $pageId = (int)($this->data['databaseRow']['uid'] ?? 0);
        $languageId = (int)($this->data['databaseRow']['sys_language_uid'] ?? 0);
        $isManual = (int)($this->data['databaseRow']['tx_readingtime_manual'] ?? 0) === 1;
        // The minutes field is editable only while the manual switch is on.
        $isReadOnly = !$isManual;

        $fieldId = htmlspecialchars(str_replace(['[', ']'], '_', $itemName));
        $inputAttributes = [
            'type' => 'number',
            'min' => '0',
            'id' => $fieldId,
            'class' => 'form-control t3js-reading-time-value',
            'value' => (string)$itemValue,
        ];
        if ($isReadOnly) {
            // Read-only: the visible input is display-only; a hidden field
            // carries the real value so it is preserved on save.
            $inputAttributes['readonly'] = 'readonly';
            $inputAttributes['disabled'] = 'disabled';
        } else {
            // Editable: the input itself submits the value.
            $inputAttributes['name'] = $itemName;
        }

        $minutesSuffix = htmlspecialchars($this->translate('pages.tx_readingtime_minutes.suffix'));
        $buttonLabel = htmlspecialchars($this->translate('button.recalculate'));

        $html = [];
        $html[] = '<div class="reading-time-field" data-page-id="' . $pageId . '" data-language-id="' . $languageId . '" data-manual="' . ($isManual ? '1' : '0') . '">';
        $html[] = '  <div class="input-group">';
        $html[] = '    <input ' . GeneralUtility::implodeAttributes($inputAttributes, true) . ' />';
        if ($isReadOnly) {
            $html[] = '    <input type="hidden" name="' . htmlspecialchars($itemName) . '" value="' . $itemValue . '" class="t3js-reading-time-hidden" />';
        }
        $html[] = '    <span class="input-group-text">' . $minutesSuffix . '</span>';
        $html[] = '    <button type="button" class="btn btn-default t3js-reading-time-recalculate">' . $buttonLabel . '</button>';
        $html[] = '  </div>';
        $html[] = '  <span class="form-text t3js-reading-time-feedback"></span>';
        $html[] = '</div>';

        $result['html'] = implode("\n", $html);
        $result['javaScriptModules'][] = JavaScriptModuleInstruction::create(
            '@b13/reading-time/recalculate.js'
        );

        return $result;
    }

    private function translate(string $key): string
    {
        $label = $GLOBALS['LANG']?->sL(
            'LLL:EXT:reading_time/Resources/Private/Language/locallang_db.xlf:' . $key
        );
        return $label !== null && $label !== '' ? $label : $key;
    }
}
