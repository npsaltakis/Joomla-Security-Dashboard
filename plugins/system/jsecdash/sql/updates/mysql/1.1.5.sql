-- File paths are case-sensitive on Linux: two files that differ only in case
-- (e.g. router.php and Router.php) must not collide on the unique key.
ALTER TABLE `#__jsecdash_filehashes` MODIFY `filepath` VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
