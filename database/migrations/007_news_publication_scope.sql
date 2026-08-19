-- +migrate Up
ALTER TABLE news
    ADD COLUMN publication_scope_organizational_unit_id BIGINT UNSIGNED NULL AFTER owner_organizational_unit_id,
    ADD CONSTRAINT fk_news_publication_scope_org FOREIGN KEY (publication_scope_organizational_unit_id) REFERENCES organizational_units(id),
    ADD INDEX idx_news_publication_scope (publication_scope_organizational_unit_id, status);

-- +migrate Down
ALTER TABLE news
    DROP FOREIGN KEY fk_news_publication_scope_org,
    DROP INDEX idx_news_publication_scope,
    DROP COLUMN publication_scope_organizational_unit_id;
