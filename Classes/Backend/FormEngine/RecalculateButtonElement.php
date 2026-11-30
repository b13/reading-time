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
 * The button calls the backend AJAX route, which sends the recalculation
 * request and returns the fresh value without saving the whole form. When the
 * manual flag is set, the JavaScript asks for confirmation before applying the
 * suggested value.
 *
 * While the field is read-only (automatic mode), it does not submit a value at
 * all, so saving the page properties never writes back a stale automatic value.
 * The button is shown only for a saved page.
 */
final class RecalculateButtonElement extends AbstractFormElement
{
    public function render(): array
    {
        $result = $this->initializeResultArray();

        $parameterArray = $this->data['parameterArray'];
        $itemName = (string)$parameterArray['itemFormElName'];
        $itemValue = (int)($parameterArray['itemFormElValue'] ?? 0);

        $row = $this->data['databaseRow'];
        // A new record has a "NEW…" placeholder uid, which casts to 0.
        $uid = (int)($row['uid'] ?? 0);
        $languageId = (int)$this->firstValue($row['sys_language_uid'] ?? 0);
        $parentId = (int)$this->firstValue($row['l10n_parent'] ?? 0);
        // Values are keyed by the default-language page plus the language.
        $pageId = $languageId > 0 && $parentId > 0 ? $parentId : $uid;
        $isManual = (int)$this->firstValue($row['tx_readingtime_manual'] ?? 0) === 1;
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
            // Read-only: display only, no name, so nothing is submitted and the
            // automatic value in the database stays untouched on save.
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
        $html[] = '        <span class="input-group-text">' . $minutesSuffix . '</span>';
        if ($uid > 0) {
            // Icon-only button (like the slug field's recalculate control) to
            // keep the field compact; the label is exposed via title/aria-label.
            $html[] = '        <button type="button" class="btn btn-default t3js-reading-time-recalculate" title="' . $buttonLabel . '" aria-label="' . $buttonLabel . '">' . $icon . '</button>';
        }
        $html[] = '      </div>';
        $html[] = '      <span class="form-text t3js-reading-time-feedback"></span>';
        $html[] = '    </div>';
        $html[] = '  </div></div>';
        $html[] = '</div>';

        $result['html'] = implode("\n", $html);
        $result['javaScriptModules'][] = JavaScriptModuleInstruction::create(
            '@b13/reading-time/recalculate.js'
        );
        $result['additionalInlineLanguageLabelFiles'][] = 'EXT:reading_time/Resources/Private/Language/locallang.xlf';

        return $result;
    }

    /**
     * FormEngine may present select and check values as arrays.
     */
    private function firstValue(mixed $value): mixed
    {
        return is_array($value) ? ($value[0] ?? 0) : $value;
    }

    private function translate(string $key): string
    {
        $label = $GLOBALS['LANG']?->sL(
            'LLL:EXT:reading_time/Resources/Private/Language/locallang_db.xlf:' . $key
        );
        return $label !== null && $label !== '' ? $label : $key;
    }
}
