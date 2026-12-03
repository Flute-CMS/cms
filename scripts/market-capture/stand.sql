UPDATE flute_users
SET name = ELT(1 + id % 40,
    'Сокол', 'Lynx', 'Борода', 'Kestrel', 'Шершень', 'Nordic', 'Ветерок', 'Grizzly', 'Пломбир', 'Arrow',
    'Карась', 'Falcon', 'Дятел', 'Mirage', 'Тополь', 'Storm', 'Филин', 'Comet', 'Горыныч', 'Bishop',
    'Вжик', 'Rogue', 'Пират', 'Saber', 'Самурай', 'Onyx', 'Комар', 'Glacier', 'Лось', 'Hawk',
    'Мастер', 'Pike', 'Стриж', 'Talon', 'Енот', 'Drift', 'Бизон', 'Ember', 'Шустрый', 'Atlas')
WHERE name REGEXP 'phpunit|e2e|test|^qa |^deleted_user|^[a-z]{1,2}[0-9a-f]{8,}$';

UPDATE flute_users SET name = 'Артём' WHERE login = 'e2e_admin';
UPDATE flute_users SET name = 'Денис', login = 'denis', uri = 'denis' WHERE login = 'admin';
UPDATE flute_players SET name = 'Денис' WHERE name = 'Admin';
UPDATE flute_users SET name = 'Ржавый', login = 'rzhavy', uri = 'rzhavy' WHERE login = 'designer';
UPDATE flute_players SET name = 'Ржавый' WHERE name = 'Designer';
UPDATE flute_users SET email = CONCAT('player', id, '@northside.gg') WHERE email IS NOT NULL;

UPDATE flute_clans SET name = 'Утренний Дозор', name_key = 'утренний дозор', tag = 'DAWN', tag_key = 'dawn' WHERE name = 'фвыфвы';

DELETE FROM flute_webhook_subscriptions;
DELETE FROM flute_audit_logs WHERE payload REGEXP 'phpunit|e2e|test|127\\.0\\.0\\.1|192\\.168\\.|CrazyPub|Cybershoke|Nixware|FunTime|Mineland|CubeCraft|Эпоха 00';
UPDATE flute_users u JOIN flute_users a ON a.login = 'e2e_admin' SET u.password = a.password WHERE u.login LIKE 'demo\_%';
UPDATE flute_servers SET rcon = NULL WHERE connect_token IS NOT NULL;
UPDATE flute_servers SET name = 'Arena 5v5' WHERE name REGEXP 'test';
-- The dev site lists real projects' servers; the catalog shows the sample community's own, on documentation
-- addresses (203.0.113.0/24). Seeds add their servers on that range already, so a rerun leaves them alone.
UPDATE flute_servers
SET name = CASE name
    WHEN 'Паблик · Эпоха 00-х' THEN 'Паблик · Northside'
    WHEN 'Dust2 · Эпоха 00-х' THEN 'Dust2 · Northside Classic'
    WHEN 'Random Skills · CrazyPub' THEN 'Random Skills · Northside'
    WHEN 'Mirage · CrazyPub' THEN 'Mirage · Northside Pro'
    WHEN 'HvH DM · Nixware' THEN 'Deathmatch · Northside'
    WHEN 'Bhop #15 · Cybershoke' THEN 'Bhop · Northside Easy'
    WHEN 'FunTime · Анархия' THEN 'Northside · Анархия'
    WHEN 'Mineland' THEN 'Northside · Мини-игры'
    WHEN 'CubeCraft · SkyBlock' THEN 'Northside · SkyBlock'
    WHEN 'Los Santos Life RP' THEN 'Northside RP · Лос-Сантос'
    ELSE name END,
    ip = CONCAT('203.0.113.', 100 + id % 150),
    port = CASE `mod` WHEN 'minecraft' THEN 25565 WHEN 'gta5' THEN 30120 WHEN 'samp' THEN 7777 WHEN '252490' THEN 28015
        ELSE 27015 END,
    display_ip = NULL
WHERE ip NOT LIKE '203.0.113.%';

-- Logins show as @handle on profiles and in lists. The sample crowd gets the handle its name reads as, every other
-- seeded account its scrubbed name and id; capture.json signs in by these, the admin as artyom.
UPDATE flute_users SET login = 'artyom' WHERE login = 'e2e_admin';
UPDATE flute_users
SET login = ELT(SUBSTRING(login, 6) + 0,
    's1mple_fan', 'kirpich', 'nightowl', 'tapok', 'headhunter', 'morkovka', 'z1ggy', 'prizrak', 'shadowfox', 'burunduk',
    'raven', 'lyoha_ak', 'frostbyte', 'pelmen', 'viper', 'zhnec', 'kotik228', 'mamba', 'sova', 'blaze',
    'baton', 'hydra', 'yozhik', 'nomad', 'shaitan', 'pixelkid', 'zubr', 'echo', 'kaktus', 'wolfram',
    'gleb', 'spectre', 'ryzhiy', 'odin', 'snickers', 'taiga', 'barsuk', 'quasar', 'shmel', 'kraken')
WHERE login REGEXP '^demo_([1-9]|[1-3][0-9]|40)$';
UPDATE flute_users
SET login = CONCAT(ELT(1 + id % 40,
    'sokol', 'lynx', 'boroda', 'kestrel', 'shershen', 'nordic', 'veterok', 'grizzly', 'plombir', 'arrow',
    'karas', 'falcon', 'dyatel', 'mirage', 'topol', 'storm', 'filin', 'comet', 'gorynych', 'bishop',
    'vzhik', 'rogue', 'pirat', 'saber', 'samurai', 'onyx', 'komar', 'glacier', 'los', 'hawk',
    'master', 'pike', 'strizh', 'talon', 'enot', 'drift', 'bizon', 'ember', 'shustry', 'atlas'), id)
WHERE login REGEXP '^(demo_|phpunit|e2e|qa_|sdtest|clans?(seed)?_)|test';
UPDATE flute_users SET uri = login WHERE uri REGEXP '^(e2e|demo_|phpunit|qa_|clans?(seed)?_)|test';
UPDATE flute_users SET balance = 20000 WHERE login = 'frostbyte';

UPDATE flute_players p
JOIN flute_player_identities i ON i.player_id = p.id AND i.type = 'user'
JOIN flute_users u ON u.id = i.external_ref
SET p.name = u.name
WHERE p.name REGEXP 'phpunit|e2e|test|^qa ';
UPDATE flute_players
SET name = ELT(1 + id % 40,
    'Сокол', 'Lynx', 'Борода', 'Kestrel', 'Шершень', 'Nordic', 'Ветерок', 'Grizzly', 'Пломбир', 'Arrow',
    'Карась', 'Falcon', 'Дятел', 'Mirage', 'Тополь', 'Storm', 'Филин', 'Comet', 'Горыныч', 'Bishop',
    'Вжик', 'Rogue', 'Пират', 'Saber', 'Самурай', 'Onyx', 'Комар', 'Glacier', 'Лось', 'Hawk',
    'Мастер', 'Pike', 'Стриж', 'Talon', 'Енот', 'Drift', 'Бизон', 'Ember', 'Шустрый', 'Atlas')
WHERE name REGEXP 'phpunit|e2e|test|^qa ';

-- Real Steam ids (the dev site met those accounts on real servers, and site users linked their own) move into the
-- seeds' sample range, 7656119810000xxxx: the game account, a profile link with its stored name and picture, and
-- commands queued with the id.
UPDATE flute_command_deliveries d
JOIN flute_player_identities i ON i.type = 'steam' AND d.command LIKE CONCAT('%', i.external_ref, '%')
SET d.command = REPLACE(d.command, i.external_ref, 76561198100005000 + i.id)
WHERE i.external_ref NOT LIKE '7656119810000%' AND i.external_ref NOT LIKE '76561198000000%';
UPDATE flute_user_social_networks s
JOIN flute_users su ON su.id = s.user_id
LEFT JOIN flute_player_identities i ON i.type = 'steam' AND i.external_ref = s.value
SET s.value = IF(s.value REGEXP '^7656119[0-9]{10}$', 76561198100005000 + COALESCE(i.id, 4000 + s.id), s.value),
    s.url = IF(s.value REGEXP '^7656119[0-9]{10}$',
        CONCAT('https://steamcommunity.com/profiles/', 76561198100005000 + COALESCE(i.id, 4000 + s.id)), NULL),
    s.name = su.name,
    s.additional = NULL
WHERE s.value NOT LIKE '7656119810000%';
UPDATE flute_player_identities i
SET i.external_ref = 76561198100005000 + i.id
WHERE i.type = 'steam' AND i.external_ref NOT LIKE '7656119810000%' AND i.external_ref NOT LIKE '76561198000000%';
UPDATE flute_command_deliveries d
JOIN flute_player_identities i ON i.player_id = d.player_id AND i.type = 'steam'
SET d.identity_value = i.external_ref
WHERE d.identity_type = 'steam' AND d.identity_value NOT LIKE '7656119810000%'
    AND d.identity_value NOT LIKE '76561198000000%';

-- Game accounts the dev site met on real servers and in parsed matches carry real people's nicknames; the sample
-- crowd's Steam ids sit in two ranges of their own, and an account tied to a site user keeps that user's name.
UPDATE flute_players p
SET p.name = CONCAT(ELT(1 + p.id % 40,
    'hoody', 'brick', 'mango', 'paprika', 'zippo', 'kefir', 'vortex', 'nimbus', 'ferrum', 'tundra',
    'gecko', 'skif', 'polar', 'mojito', 'karbon', 'sputnik', 'oladik', 'bober', 'kalash', 'stinger',
    'flint', 'yeti', 'basil', 'krendel', 'lucky', 'panda', 'goblin', 'volt', 'kroha', 'sonya',
    'jinx', 'lemur', 'borsch', 'pixl', 'cobra', 'frost', 'tank', 'dingo', 'kitty', 'vandal'),
    ELT(1 + (p.id DIV 40 + p.id) % 8, '', '_', '228', 'xd', '1337', '_ak', '-', '88'))
WHERE NOT EXISTS (SELECT 1 FROM flute_player_identities u WHERE u.player_id = p.id AND u.type = 'user')
    AND EXISTS (SELECT 1 FROM flute_player_identities s WHERE s.player_id = p.id AND s.type = 'steam'
        AND s.external_ref NOT LIKE '765611980000001%' AND s.external_ref NOT LIKE '765611981000012%');

UPDATE flute_roles SET name = ELT(1 + (id DIV 10) % 4, 'Стример', 'Помощник', 'Ивент-мейкер', 'Контент-мейкер')
WHERE name REGEXP 'phpunit|e2e|test|^qa |фыв|вфы';
UPDATE flute_roles SET name = CASE name WHEN 'New role' THEN 'Стример' WHEN 'Новая роль' THEN 'Картограф' ELSE 'Ивент-мейкер' END
WHERE name IN ('New role', 'Новая роль', 'пенис хер');
UPDATE flute_balance_histories SET description = 'Корректировка баланса администратором'
WHERE description REGEXP 'phpunit|e2e|test|^qa ';
UPDATE flute_user_blocks SET reason = 'Спам в личных сообщениях' WHERE reason REGEXP 'phpunit|e2e|test|^qa ';
DELETE FROM flute_content_reports WHERE subject_title REGEXP 'phpunit|e2e|test|^qa |фыв|вфы';
-- Notifications keep the server names and links of the moment they were sent: those of junk servers go, links lead
-- to the stand.
DELETE FROM flute_notifications
WHERE CONCAT_WS(' ', title, content, url, extra_data) REGEXP 'phpunit|e2e|test|^qa |фыв|вфы|ывф|FunTime|CrazyPub|Cybershoke|Nixware|Mineland|CubeCraft';
UPDATE flute_notifications
SET url = REPLACE(url, 'http://localhost:8088', ''), extra_data = REPLACE(extra_data, 'http://localhost:8088', '')
WHERE CONCAT_WS(' ', url, extra_data) LIKE '%localhost:8088%';
DELETE FROM flute_command_deliveries WHERE source_module REGEXP 'phpunit|e2e|test' OR command REGEXP 'phpunit|e2e|test';
-- Game admin systems are read from the stand's own copy of their tables, which stand.sh fills.
UPDATE flute_database_connections SET dbname = CONCAT(DATABASE(), '_plugins') WHERE dbname = 'flute_demo_plugins';

UPDATE flute_comments SET body = 'Ждал больше карт, но ранги зашли.' WHERE body REGEXP 'хуйн';
UPDATE flute_user_blocks SET reason = 'Мультиаккаунт' WHERE reason REGEXP '[Тт]естов';
