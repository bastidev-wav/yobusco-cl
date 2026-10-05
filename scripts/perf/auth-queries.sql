-- Consultas típicas de usuarios con sesión, con un usuario "pesado" de la base de pruebas (yobusco_perf).
-- Uso: mysql yobusco_perf -t < scripts/perf/auth-queries.sql
SET @u = (SELECT user_id FROM (SELECT initiator_id AS user_id, COUNT(*) c FROM conversations GROUP BY initiator_id ORDER BY c DESC LIMIT 1) t);
SET @conv = (SELECT id FROM conversations WHERE initiator_id = @u LIMIT 1);
SET @now = NOW();

SELECT 'conversaciones del usuario' AS consulta, COUNT(*) AS n FROM conversations WHERE initiator_id = @u OR recipient_id = @u;

EXPLAIN SELECT c.*, IF(c.initiator_id = @u, c.recipient_id, c.initiator_id) AS other_id FROM conversations c
 JOIN users u ON u.id = IF(c.initiator_id = @u, c.recipient_id, c.initiator_id)
 LEFT JOIN user_profiles p ON p.user_id = u.id LEFT JOIN listings l ON l.id = c.listing_id
 WHERE (c.initiator_id = @u AND c.initiator_archived = 0) OR (c.recipient_id = @u AND c.recipient_archived = 0)
 ORDER BY COALESCE(c.last_message_at, c.created_at) DESC LIMIT 200;

EXPLAIN SELECT COALESCE(SUM(IF(initiator_id = @u, initiator_unread, recipient_unread)), 0) FROM conversations
 WHERE (initiator_id = @u AND initiator_archived = 0) OR (recipient_id = @u AND recipient_archived = 0);

EXPLAIN SELECT * FROM messages WHERE conversation_id = @conv AND id > 0 AND deleted_at IS NULL ORDER BY id ASC LIMIT 100;
EXPLAIN SELECT COUNT(*) FROM notifications WHERE user_id = @u AND read_at IS NULL;
EXPLAIN SELECT * FROM notifications WHERE user_id = @u ORDER BY id DESC LIMIT 20;
EXPLAIN SELECT listing_id FROM favorites WHERE user_id = @u AND listing_id IN (1,2,3,4,5,6,7,8);
EXPLAIN SELECT * FROM listings WHERE user_id = @u AND deleted_at IS NULL ORDER BY id DESC LIMIT 20;
EXPLAIN SELECT COUNT(*) FROM listings WHERE user_id = @u AND status IN ('published','pending','paused') AND deleted_at IS NULL;
EXPLAIN SELECT status, COUNT(*) FROM listings WHERE deleted_at IS NULL GROUP BY status;
EXPLAIN SELECT COUNT(*) FROM listings WHERE status = 'pending' AND deleted_at IS NULL;
EXPLAIN SELECT event, COUNT(*) FROM analytics_events WHERE created_at >= @now - INTERVAL 30 DAY GROUP BY event;
EXPLAIN SELECT DATE(created_at) d, COUNT(*) FROM users WHERE created_at >= @now - INTERVAL 30 DAY GROUP BY d;
EXPLAIN SELECT * FROM users WHERE (first_name LIKE '%Ana%' OR last_name LIKE '%Ana%' OR email LIKE '%Ana%') AND deleted_at IS NULL ORDER BY id DESC LIMIT 25;
EXPLAIN SELECT query, COUNT(*) c FROM search_logs WHERE created_at >= @now - INTERVAL 30 DAY GROUP BY normalized ORDER BY c DESC LIMIT 20;
EXPLAIN SELECT l.id FROM listings l WHERE l.status = 'published' AND l.expires_at <= @now AND l.deleted_at IS NULL LIMIT 500;
EXPLAIN SELECT id FROM messages WHERE id > 299000 ORDER BY id LIMIT 500;
