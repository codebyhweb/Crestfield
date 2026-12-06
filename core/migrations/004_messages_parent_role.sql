-- =========================================================================
-- 004_messages_parent_role.sql
-- -------------------------------------------------------------------------
-- The parent portal sends and reads messages using sender_type /
-- receiver_type = 'Parent', but `messages` was created with
--     enum('Student','Staff','Admin')
-- so every parent message INSERT was rejected
-- ("Data truncated for column 'receiver_type'") and every parent inbox query
-- matched zero rows.
--
-- This widens both enum columns to include 'Parent'.
-- Safe to re-run (idempotent MODIFY).
-- =========================================================================

ALTER TABLE `messages`
    MODIFY COLUMN `sender_type`   ENUM('Student','Staff','Admin','Parent')
        CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
    MODIFY COLUMN `receiver_type` ENUM('Student','Staff','Admin','Parent')
        CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL;
