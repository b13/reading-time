<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Command;

use B13\ReadingTime\Http\InternalRequestService;
use B13\ReadingTime\Service\ActivationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Recalculates the reading time of existing pages.
 *
 * Values are calculated when content changes. Pages that existed before the
 * extension was installed, or before their page type was activated, get their
 * first value from this command. It sends one recalculation request per page
 * and language, exactly like the content-save trigger.
 */
#[AsCommand(
    name: 'reading-time:recalculate',
    description: 'Recalculate the reading time of all active pages, or of the given page ids.'
)]
final class RecalculateCommand extends Command
{
    public function __construct(
        private readonly ActivationService $activationService,
        private readonly InternalRequestService $internalRequestService,
        private readonly ConnectionPool $connectionPool,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'pages',
            InputArgument::OPTIONAL | InputArgument::IS_ARRAY,
            'Page ids (default language). Without ids, all pages where reading time is active are recalculated.'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $pageIds = array_values(array_filter(array_map('intval', (array)$input->getArgument('pages'))));
        if ($pageIds === []) {
            $pageIds = $this->fetchDefaultLanguagePageIds();
        }

        $sent = 0;
        $failed = 0;
        foreach ($pageIds as $pageId) {
            if (!$this->activationService->isActiveForPageId($pageId)) {
                continue;
            }
            foreach ($this->internalRequestService->getLanguageIds($pageId) as $languageId) {
                if ($this->activationService->fetchLocalizedPage($pageId, $languageId) === null) {
                    continue;
                }
                if ($this->internalRequestService->triggerRecalculation($pageId, $languageId)) {
                    $sent++;
                } else {
                    $failed++;
                    $io->warning(sprintf('Page %d, language %d could not be recalculated. See the TYPO3 log for details.', $pageId, $languageId));
                }
            }
        }

        $io->success(sprintf('Recalculated %d page translation(s), %d failed.', $sent, $failed));
        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @return list<int>
     */
    private function fetchDefaultLanguagePageIds(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));

        return array_map('intval', $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, \Doctrine\DBAL\ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter(0, \Doctrine\DBAL\ParameterType::INTEGER)),
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchFirstColumn());
    }
}
