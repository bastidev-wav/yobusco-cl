-- Datos sintéticos para medir rendimiento (base SEPARADA, p. ej. yobusco_perf; NUNCA la de desarrollo ni producción).
--
-- Escala por defecto: 20.000 usuarios · 150.000 publicaciones · 120.000 fotos · 100.000 favoritos · 60.000 conversaciones ·
-- 300.000 mensajes · 200.000 notificaciones · 100.000 eventos · 50.000 búsquedas. Se ajusta con las variables de abajo.
-- Requiere MariaDB con el motor SEQUENCE y las tablas de referencia (regiones, comunas, categorías, roles) ya cargadas:
--   mysqldump --no-data yobusco | mysql yobusco_perf   y luego las tablas de referencia (ver scripts/perf/README.md).

SET @users    = 20000;
SET @listings = 150000;
SET @images   = 120000;
SET @favs     = 100000;
SET @convs    = 60000;
SET @msgs     = 300000;
SET @notes    = 200000;
SET @events   = 100000;
SET @searches = 50000;

SET FOREIGN_KEY_CHECKS = 0;
SET UNIQUE_CHECKS = 0;

SET @role  = (SELECT id FROM roles WHERE code = 'USER' LIMIT 1);
SET @ncat  = (SELECT COUNT(*) FROM categories);
SET @ncom  = (SELECT COUNT(*) FROM communes);

-- ---------------------------------------------------------------------------------------------------------- usuarios
INSERT INTO users (uuid, role_id, email, phone, password_hash, first_name, last_name, status, email_verified_at, terms_accepted_at, privacy_accepted_at, created_at, updated_at)
SELECT UUID(), @role, CONCAT('perf', seq, '@example.test'), CONCAT('+569', LPAD(10000000 + seq, 8, '0')), '$argon2id$v=19$m=19456,t=2,p=1$perf$perf', ELT(1 + seq % 6, 'Ana', 'Beto', 'Carla', 'Diego', 'Elena', 'Felipe'), ELT(1 + seq % 5, 'Soto', 'Rojas', 'Pérez', 'Muñoz', 'Díaz'),
       'active', NOW(), NOW(), NOW(), NOW() - INTERVAL (seq % 400) DAY, NOW()
FROM seq_1_to_20000;

INSERT INTO user_profiles (user_id, display_name_mode, created_at, updated_at)
SELECT id, 'full', NOW(), NOW() FROM users WHERE email LIKE 'perf%@example.test';

INSERT INTO credits (user_id, balance, lifetime_earned, lifetime_spent, created_at, updated_at)
SELECT id, 0, 0, 0, NOW(), NOW() FROM users WHERE email LIKE 'perf%@example.test';

SET @first_user = (SELECT MIN(id) FROM users WHERE email LIKE 'perf%@example.test');

-- ---------------------------------------------------------------------------------------------------- publicaciones
-- 80 % publicadas, 8 % pausadas, 7 % vencidas, 5 % en revisión. Títulos con vocabulario repetido para ejercitar FULLTEXT.
INSERT INTO listings (user_id, type, status, category_id, subcategory_id, title, slug, description, price, currency, price_mode, price_clp, region_id, commune_id, city,
                      lat, lng, location_precision, search_text, views_count, favorites_count, moderation_status, published_at, expires_at, created_at, updated_at, wizard_step)
SELECT @first_user + (seq % 20000),
       ELT(1 + seq % 8, 'PRODUCT', 'PRODUCT', 'PRODUCT', 'SERVICE', 'PROPERTY_RENT', 'PROPERTY_SALE', 'JOB', 'REQUEST'),
       'published',
       1 + seq % @ncat, NULL,
       CONCAT(ELT(1 + seq % 12, 'Bicicleta', 'Notebook', 'Departamento', 'Sofá', 'Cámara', 'Servicio de gasfitería', 'Auto', 'Refrigerador', 'Clases de inglés', 'Casa', 'Celular', 'Mesa de comedor'), ' ',
              ELT(1 + seq % 7, 'usado', 'nuevo', 'en excelente estado', 'oferta', 'con garantía', 'barato', 'urgente'), ' ', ELT(1 + seq % 9, 'Santiago', 'Concepción', 'Valparaíso', 'Ñuñoa', 'Temuco', 'Antofagasta', 'La Serena', 'Puerto Montt', 'Rancagua'), ' #', seq),
       CONCAT('perf-', seq), 'Descripción de prueba para medir el rendimiento de la búsqueda y los listados con volumen realista de datos.',
       1000 + (seq * 37) % 5000000, 'CLP', 'fixed', 1000 + (seq * 37) % 5000000, NULL, 1 + seq % @ncom, 'Ciudad',
       -33.0 - (seq % 1000) / 100, -70.0 - (seq % 700) / 100, 'approximate',
       CONCAT('perf ', seq, ' ', ELT(1 + seq % 12, 'bicicleta', 'notebook', 'departamento', 'sofa', 'camara', 'gasfiteria', 'auto', 'refrigerador', 'ingles', 'casa', 'celular', 'mesa')),
       seq % 500, seq % 40, 'approved', NOW() - INTERVAL (seq % 300) DAY, NOW() + INTERVAL (30 - CAST(seq % 60 AS SIGNED)) DAY, NOW() - INTERVAL (seq % 300) DAY, NOW(), 99
FROM seq_1_to_150000;

-- Estados y subcategorías coherentes
UPDATE listings SET status = ELT(1 + id % 20, 'paused', 'paused', 'expired', 'expired', 'expired', 'pending', 'pending', 'pending', 'rejected', 'draft',
                                'published', 'published', 'published', 'published', 'published', 'published', 'published', 'published', 'published', 'published')
WHERE slug LIKE 'perf-%';
UPDATE listings l JOIN subcategories s ON s.category_id = l.category_id AND s.id = (SELECT MIN(id) FROM subcategories WHERE category_id = l.category_id) SET l.subcategory_id = s.id WHERE l.slug LIKE 'perf-%';
UPDATE listings SET region_id = (SELECT region_id FROM communes WHERE id = listings.commune_id) WHERE slug LIKE 'perf-%';
UPDATE listings SET featured_until = NOW() + INTERVAL 5 DAY WHERE slug LIKE 'perf-%' AND id % 50 = 0;
UPDATE listings SET promoted_until = NOW() + INTERVAL 5 DAY WHERE slug LIKE 'perf-%' AND id % 120 = 0;
UPDATE listings SET sponsored_until = NOW() + INTERVAL 5 DAY WHERE slug LIKE 'perf-%' AND id % 400 = 0;

INSERT INTO products (listing_id, item_condition, quantity)
SELECT id, ELT(1 + id % 3, 'new', 'used', 'like_new'), 1 FROM listings WHERE slug LIKE 'perf-%' AND type = 'PRODUCT';

-- ----------------------------------------------------------------------------------------------------------- fotos
INSERT INTO media_assets (uuid, owner_user_id, context, kind, mime, extension, bytes, width, height, sha256, moderation_status, created_at)
SELECT UUID(), @first_user + (seq % 20000), 'listing', 'image', 'image/webp', 'webp', 40000, 800, 600, SHA2(CONCAT('perf-img-', seq), 256), 'safe', NOW() FROM seq_1_to_120000;

SET @first_media = (SELECT MIN(id) FROM media_assets WHERE sha256 = SHA2('perf-img-1', 256));
INSERT INTO listing_images (listing_id, media_asset_id, is_primary, position, created_at)
SELECT (SELECT MIN(id) FROM listings WHERE slug = 'perf-1') + seq - 1, @first_media + seq - 1, 1, 0, NOW() FROM seq_1_to_120000;

-- --------------------------------------------------------------------------------------------- favoritos y mensajería
INSERT IGNORE INTO favorites (user_id, listing_id, created_at)
SELECT @first_user + (seq * 7) % 20000, (SELECT MIN(id) FROM listings WHERE slug = 'perf-1') + (seq * 13) % 150000, NOW() - INTERVAL (seq % 200) DAY FROM seq_1_to_100000;

INSERT INTO conversations (listing_id, initiator_id, recipient_id, status, initiator_unread, recipient_unread, initiator_archived, recipient_archived, last_message_at, created_at, updated_at)
SELECT (SELECT MIN(id) FROM listings WHERE slug = 'perf-1') + (seq * 11) % 150000, @first_user + (seq * 3) % 20000, @first_user + (seq * 5 + 1) % 20000, 'open', seq % 3, 0, 0, 0, NOW() - INTERVAL (seq % 90) DAY, NOW() - INTERVAL (seq % 90) DAY, NOW()
FROM seq_1_to_60000;

SET @first_conv = (SELECT MIN(id) FROM conversations WHERE initiator_id >= @first_user);
INSERT INTO messages (conversation_id, sender_id, type, body, created_at)
SELECT @first_conv + (seq % 60000), @first_user + (seq * 3) % 20000, 'text', CONCAT('Mensaje de prueba número ', seq), NOW() - INTERVAL (seq % 90) DAY FROM seq_1_to_300000;

-- ---------------------------------------------------------------------------------------- notificaciones y analítica
INSERT INTO notifications (user_id, type, title, body, created_at)
SELECT @first_user + (seq % 20000), ELT(1 + seq % 4, 'new_message', 'listing_approved', 'payment', 'renewal'), 'Aviso de prueba', 'Cuerpo del aviso de prueba', NOW() - INTERVAL (seq % 120) DAY FROM seq_1_to_200000;

INSERT INTO analytics_events (event, user_id, listing_id, created_at)
SELECT ELT(1 + seq % 4, 'listing_view', 'search', 'contact_user', 'favorite'), @first_user + (seq % 20000), (SELECT MIN(id) FROM listings WHERE slug = 'perf-1') + (seq % 150000), NOW() - INTERVAL (seq % 60) DAY FROM seq_1_to_100000;

INSERT INTO search_logs (query, normalized, results_count, created_at)
SELECT ELT(1 + seq % 10, 'bicicleta', 'depto ñuñoa', 'notebook usado', 'gasfiter', 'auto', 'casa arriendo', 'celular', 'sofa', 'clases', 'mesa'), ELT(1 + seq % 10, 'bicicleta', 'depto nunoa', 'notebook usado', 'gasfiter', 'auto', 'casa arriendo', 'celular', 'sofa', 'clases', 'mesa'), seq % 50, NOW() - INTERVAL (seq % 60) DAY
FROM seq_1_to_50000;

SET UNIQUE_CHECKS = 1;
SET FOREIGN_KEY_CHECKS = 1;

ANALYZE TABLE listings, users, products, listing_images, favorites, conversations, messages, notifications, analytics_events, search_logs;
SELECT 'listings' AS tabla, COUNT(*) AS filas FROM listings UNION ALL SELECT 'users', COUNT(*) FROM users UNION ALL SELECT 'messages', COUNT(*) FROM messages UNION ALL SELECT 'notifications', COUNT(*) FROM notifications;
