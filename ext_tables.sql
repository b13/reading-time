CREATE TABLE pages (
    tx_readingtime_enable tinyint(1) DEFAULT 0 NOT NULL,
    tx_readingtime_manual tinyint(1) DEFAULT 0 NOT NULL,
    tx_readingtime_minutes int(11) unsigned DEFAULT 0 NOT NULL,
    tx_readingtime_words int(11) unsigned DEFAULT 0 NOT NULL,
    tx_readingtime_calculated_at int(11) DEFAULT 0 NOT NULL
);
