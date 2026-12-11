-- ============================================================
-- BTA-SPOT REQUIRED DATA
-- Run this script after the database schema script.
-- ============================================================

-- Categories required by the application.
INSERT INTO categories (name)
SELECT seed.name
FROM (VALUES
    ('IDs and Documents'),
    ('Wallets and Pouches'),
    ('Phones and Gadgets'),
    ('Chargers, Cables and Accessories'),
    ('Keys and Keychains'),
    ('Bags'),
    ('Books and School Supplies'),
    ('Clothing and Wearables'),
    ('Umbrellas'),
    ('Bottles and Food Containers'),
    ('Others')
) AS seed(name)
WHERE NOT EXISTS (
    SELECT 1 FROM categories existing WHERE existing.name = seed.name
);

-- Campus locations used by found items and lost reports.
INSERT IGNORE INTO locations (name)
VALUES
    ('Library'),
    ('Computer Laboratory'),
    ('Covered Court'),
    ('Canteen'),
    ('Room 101'),
    ('Room 102'),
    ('Room 103'),
    ('Room 104'),
    ('Room 201'),
    ('Room 202'),
    ('Room 203'),
    ('Room 204'),
    ('Room 301'),
    ('Room 302'),
    ('Room 303'),
    ('Room 304'),
    ('AVR 101'),
    ('AVR 102'),
    ('AVR 201'),
    ('AVR 202'),
    ('Main Gate / Guardhouse'),
    ('Student Lounge (Main Gate)'),
    ('Student Lounge (Admin)'),
    ('Student Lounge (Eco Park)'),
    ('Eco-Park'),
    ('Eco-Park Washroom'),
    ('1st Floor Washroom'),
    ('2nd Floor Washroom');

-- Bootstrap the first Super Administrator.
--
-- Default credentials:
--   name:     Super Administrator
--   password: ChangeMe123!
--
-- Change this password immediately after the first login.
INSERT INTO admins (name, password, role)
SELECT 'Super Administrator', '$2y$12$gy501sSTZLDJxTQrv.sNNu6FgpLvDA93BP98dBu4/npDjhPIHPdIW', 'super_admin'
WHERE NOT EXISTS (
    SELECT 1 FROM admins
);

-- Bootstrap the account reviewer used for student registration review.
--
-- Default credentials:
--   name:     Account Reviewer
--   password: ReviewMe123!
--
-- Change this password after the first login.
INSERT INTO admins (name, password, role)
SELECT 'Account Reviewer', '$2y$12$KszfQWjbpOrFtkLd8o0KI.toMVl40BLp5KAjsGd6PL58cwl83erre', 'ac_reviewer'
WHERE NOT EXISTS (
    SELECT 1 FROM admins WHERE name = 'Account Reviewer'
);

-- Bootstrap a regular Administrator for claim/item management demos.
--
-- Default credentials:
--   name:     Admin User
--   password: AdminPass123!
--
-- Change this password after the first login.
INSERT INTO admins (name, password, role)
SELECT 'Admin User', '$2y$12$1q7PFGnAEHZou3G4jIHNeuwsBQ2s9trq9msefIddiyTg0ll653P2q', 'admin'
WHERE NOT EXISTS (
    SELECT 1 FROM admins WHERE name = 'Admin User'
);