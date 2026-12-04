-- The content of the documentation images. Plain SQL for core tables.
-- One standard page with four text elements in the main column; its reading
-- time is calculated after the import (setup-typo3.sh, step 6).
DELETE FROM pages;
DELETE FROM tt_content;
DELETE FROM sys_refindex;

INSERT INTO pages (uid, pid, title, slug, doktype, is_siteroot, hidden, sorting, tstamp, crdate) VALUES
    (1, 0, 'Planning a Site Relaunch', '/', 1, 1, 0, 256, 1767225600, 1767225600);

INSERT INTO tt_content (uid, pid, CType, header, bodytext, colPos, sorting, tstamp, crdate) VALUES
    (1, 1, 'text', 'Why Relaunch at All?', '<p>A relaunch is rarely about a new look alone. Most teams start one because the site has become hard to change: every new page needs a developer, the navigation no longer matches how people search, and nobody is sure which of the old templates are still in use.</p><p>Before anyone opens a design tool, write down what the new site has to do better than the old one. Three or four concrete goals are enough. They decide every argument later, from the page tree to the choice of content elements.</p>', 0, 256, 1767225600, 1767225600),
    (2, 1, 'text', 'Start With the Content', '<p>Make a list of every page the site has today and mark what happens to it: keep, merge, rewrite, or remove. The list is tedious to build and saves weeks later, because it shows how much text really has to move and who has to write it.</p><p>Content that nobody owns is the biggest risk of a relaunch. A page without an editor will be copied over unchanged and outdated on the first day. Give every section of the new site a name, not a department.</p>', 0, 512, 1767225600, 1767225600),
    (3, 1, 'text', 'Plan the Structure', '<p>The page tree is the backbone of the site. Sketch it on paper first and test it with a few real questions from visitors: where would you look for opening hours, for a price, for a contact person? If the answer takes more than two clicks, the structure is not ready yet.</p><p>Keep the number of templates small. Every template is a promise that someone will maintain it. A handful of flexible layouts with clear content elements serves editors better than a special case for every page.</p>', 0, 768, 1767225600, 1767225600),
    (4, 1, 'text', 'Migrate, Then Measure', '<p>Plan the migration as its own project with its own schedule. Redirects for every old address, a check of internal links, and a final round of proofreading take longer than expected, and they decide whether search engines and returning visitors find their way.</p><p>After the launch, look at the numbers you wrote down at the start. Did the goals move? The first weeks show which pages work and which need a second pass, and that second pass is where a relaunch really pays off.</p>', 0, 1024, 1767225600, 1767225600);
