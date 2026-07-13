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
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;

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

        // Unique id shared by the input and its <label for>, matching how the
        // core elements build the label so this field aligns with the others.
        $fieldId = StringUtility::getUniqueId('formengine-reading-time-');
        $renderedLabel = $this->renderLabel($fieldId);

        $fieldInformationResult = $this->renderFieldInformation();
        $fieldInformationHtml = $fieldInformationResult['html'];
        $result = $this->mergeChildReturnIntoExistingResult($result, $fieldInformationResult, false);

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
        $icon = GeneralUtility::makeInstance(IconFactory::class)
            ->getIcon('actions-refresh', IconSize::SMALL)
            ->render();

        $html = [];
        $html[] = $renderedLabel;
        $html[] = '<div class="formengine-field-item t3js-formengine-field-item">';
        $html[] = $fieldInformationHtml;
        $html[] = '  <div class="form-wizards-wrap"><div class="form-wizards-item-element">';
        $html[] = '    <div class="reading-time-field" data-page-id="' . $pageId . '" data-language-id="' . $languageId . '" data-manual="' . ($isManual ? '1' : '0') . '">';
        $html[] = '      <div class="input-group">';
        $html[] = '        <input ' . GeneralUtility::implodeAttributes($inputAttributes, true) . ' />';
        if ($isReadOnly) {
            $html[] = '        <input type="hidden" name="' . htmlspecialchars($itemName) . '" value="' . $itemValue . '" class="t3js-reading-time-hidden" />';
        }
        $html[] = '        <span class="input-group-text">' . $minutesSuffix . '</span>';
        // Icon-only button (like the slug field's recalculate control) to keep
        // the field compact; the label is exposed via title/aria-label.
        $html[] = '        <button type="button" class="btn btn-default t3js-reading-time-recalculate" title="' . $buttonLabel . '" aria-label="' . $buttonLabel . '">' . $icon . '</button>';
        $html[] = '      </div>';
        $html[] = '      <span class="form-text t3js-reading-time-feedback"></span>';
        $html[] = '    </div>';
        $html[] = '  </div></div>';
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
