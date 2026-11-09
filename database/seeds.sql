-- ===========================================================================
-- SkipLyne - development seed data
--
-- Run after schema.sql:  mysql -u root -p canteen_db < database/seeds.sql
--
-- Every demo account below uses the password:  SkipLyne#2026
-- Change or remove these accounts before deploying to production.
-- ===========================================================================

USE canteen_db;

INSERT INTO users (full_name, email, password_hash, role, is_active)
VALUES
    ('Amina Bello',  'admin@skipline.test',   '$2y$10$kTOgkyX0OExzvwJrYsl1E.macI0T1WxdGm.IBOO6C3F3KSvFzb7te', 'admin',   1),
    ('Chidi Okeke',  'staff@skipline.test',   '$2y$10$kTOgkyX0OExzvwJrYsl1E.macI0T1WxdGm.IBOO6C3F3KSvFzb7te', 'staff',   1),
    ('Tola Adeyemi', 'student@skipline.test', '$2y$10$kTOgkyX0OExzvwJrYsl1E.macI0T1WxdGm.IBOO6C3F3KSvFzb7te', 'student', 1),
    ('Mrs. Nwosu',   'teacher@skipline.test', '$2y$10$kTOgkyX0OExzvwJrYsl1E.macI0T1WxdGm.IBOO6C3F3KSvFzb7te', 'teacher', 1)
ON DUPLICATE KEY UPDATE
    full_name     = VALUES(full_name),
    password_hash = VALUES(password_hash),
    role          = VALUES(role),
    is_active     = VALUES(is_active);
