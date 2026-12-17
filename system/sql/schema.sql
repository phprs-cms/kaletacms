-- Kaleta - database structure
--
-- Table and column names are Czech. The "ka_" prefix is replaced with the prefix from config.php during installation.
-- Older column names remain: idc = news item id, tema/idt = category, ido = media item, idu = user.
-- InnoDB with foreign keys, utf8mb4, passwords via password_hash().
--
-- This file is always the complete current schema for a new installation. Every change is also written
-- as a migration to system/sql/migrace/NNNN-popis.sql, so existing sites update by themselves.
-- 4.0: the migrations up to the final 3.x release, database version 145 (Core\Migration::BASELINE), are gone and 4.0
-- refuses an older database; this file is that baseline plus the 4.x migrations in the folder.

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- Admin users
-- ---------------------------------------------------------------------------
CREATE TABLE ka_uzivatele (
    idu            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user           VARCHAR(40)  NOT NULL,                 -- sign-in name
    password       VARCHAR(255) NOT NULL,                 -- password_hash()
    jmeno          VARCHAR(100) NOT NULL DEFAULT '',
    email          VARCHAR(190) NOT NULL DEFAULT '',
    url            VARCHAR(255) NOT NULL DEFAULT '',
    admin          TINYINT UNSIGNED NOT NULL DEFAULT 0,   -- role: 0 author, 1 editor, 2 administrator
    role           INT UNSIGNED NULL,                     -- custom role (ka_role); NULL = only the level from admin
    blokovat       BOOL NOT NULL DEFAULT 0,
    blokovano_automaticky DATETIME NULL,                  -- when the automatic suspension blocked the account (Core\SecurityHygiene); NULL = not by it
    pocet_chyb     SMALLINT UNSIGNED NOT NULL DEFAULT 0,  -- failed sign-ins in a row
    zamceno_do     DATETIME NULL,                         -- temporary lock after 10 failed sign-ins
    obnova_otisk   CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin     NOT NULL DEFAULT '',      -- sha256 of the one-time token for a password reset by e-mail; empty = nothing pending
    obnova_cas     DATETIME NULL,                         -- when the password reset link was sent (valid for an hour)
    totp_tajemstvi VARCHAR(255) NOT NULL DEFAULT '',      -- two-factor sign-in (TOTP); empty = off; 3.39 (N106): sealed with the key in config.php ("kaleta-sealed:…", Core\Vault)
    totp_zalozni   TEXT NULL,                             -- JSON: hashes of one-time backup codes
    posledni_login DATETIME NULL,                         -- last completed sign-in to the administration
    potvrzeno      DATETIME NULL,                         -- created or last confirmed by an administrator (saved in Users, reactivated) – the unused-account check counts from it
    jazyk          VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',            -- admin language; '' = Czech
    register       VARCHAR(10) NOT NULL DEFAULT '',        -- form of address in the German administration: '' = formal (Sie), 'informal' = du
    pozice         VARCHAR(100) NOT NULL DEFAULT '',      -- position in the company (bio of the news author)
    foto           VARCHAR(255) NOT NULL DEFAULT '',
    bio            TEXT NULL,                             -- a few sentences about the author
    team_item_id   INT UNSIGNED NULL,                     -- the person's record in the Team collection (3.14, Builder\TeamRecord); NULL = by the e-mail
    notify_email   VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT 'instant', -- e-mail for notifications: instant | daily | off (3.26, migration 0112)
    passkey_handle VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '', -- opaque WebAuthn user handle (base64url, 3.35, migration 0121); '' = none yet
    passkey_only   BOOL NOT NULL DEFAULT 0,                -- the account signs in with a passkey only (applies once it has a working passkey; 3.35)
    phone          VARCHAR(40)  NOT NULL DEFAULT '',      -- work phone, shown to colleagues and in the fallback e-mail signature (3.37, migration 0122)
    sign_in_epoch  INT UNSIGNED NOT NULL DEFAULT 0,       -- raised by every change of the second factor; other sign-ins with an older value end (3.41 N116, migration 0130)
    department_id  INT UNSIGNED NULL,                     -- ka_departments.id (3.42, migration 0132); no foreign key – a removed department leaves NULL in code
    reports_to     INT UNSIGNED NULL,                     -- the account this person reports to (3.42); escalation of overdue tasks, the org chart
    PRIMARY KEY (idu),
    UNIQUE KEY uq_user (user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Custom roles: a named set of admin sections and a level (0 = writes own news items, 1 = publishes and manages everyone's content).
CREATE TABLE ka_role (
    idr     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nazev   VARCHAR(60)  NOT NULL,
    popis   VARCHAR(200) NOT NULL DEFAULT '',
    uroven  TINYINT UNSIGNED NOT NULL DEFAULT 0,
    moduly  VARCHAR(1000) NOT NULL DEFAULT '',            -- comma-separated section identifiers
    PRIMARY KEY (idr),
    UNIQUE KEY uq_role_nazev (nazev)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- User access to an admin module
CREATE TABLE ka_uzivatele_prava (
    fk_id_user   INT UNSIGNED NOT NULL,
    ident_modulu VARCHAR(30)  NOT NULL,
    PRIMARY KEY (fk_id_user, ident_modulu),
    CONSTRAINT fk_prava_user FOREIGN KEY (fk_id_user) REFERENCES ka_uzivatele (idu) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;


-- ---------------------------------------------------------------------------
-- Configuration
-- ---------------------------------------------------------------------------
CREATE TABLE ka_nastaveni (
    promenna VARCHAR(60) NOT NULL,
    hodnota  TEXT NOT NULL,
    PRIMARY KEY (promenna)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;



-- ---------------------------------------------------------------------------
-- Categories and news
-- ---------------------------------------------------------------------------
CREATE TABLE ka_kategorie (
    idt       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nazev     VARCHAR(100) NOT NULL,
    seo_link  VARCHAR(120) NOT NULL,
    popis     TEXT NOT NULL,
    hodnost   SMALLINT UNSIGNED NOT NULL DEFAULT 100,     -- order, higher = higher up
    jazyk     VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',                -- language version; '' = the site's default language
    preklad_z INT UNSIGNED NULL,                          -- counterpart in the default language (hreflang, language switcher)
    PRIMARY KEY (idt),
    UNIQUE KEY uq_topic_jazyk_seo (jazyk, seo_link),           -- per language (3.9); the global key is gone since 3.19 (migration 0106, Core\Slug)
    KEY ix_topic_seo (seo_link)                                 -- lookups in any language version (3.19, migration 0105)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;




CREATE TABLE ka_novinky (
    idc            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    seo_link       VARCHAR(160) NOT NULL,
    titulek        VARCHAR(255) NOT NULL,
    uvod           MEDIUMTEXT NOT NULL,                   -- intro
    text           MEDIUMTEXT NOT NULL,
    obrazek        VARCHAR(255) NOT NULL DEFAULT '',      -- featured image
    obrazek_popis  VARCHAR(300) NOT NULL DEFAULT '',      -- caption of the featured image (empty = the caption from the media library)
    obrazek_autor  VARCHAR(120) NOT NULL DEFAULT '',      -- author of the featured image (empty = the author from the media library)
    tema           INT UNSIGNED NOT NULL,                 -- category
    autor          INT UNSIGNED NULL,
    datum          DATETIME NOT NULL,                     -- publish date (also a future one)
    visible        BOOL NOT NULL DEFAULT 0,               -- published news item (otherwise a draft)
    t_slova        VARCHAR(500) NOT NULL DEFAULT '',      -- keywords
    seo_titulek    VARCHAR(255) NOT NULL DEFAULT '',      -- custom <title>, empty = the title
    seo_popis      VARCHAR(320) NOT NULL DEFAULT '',      -- custom meta description, empty = from the intro
    noindex        BOOL NOT NULL DEFAULT 0,
    canonical_url  VARCHAR(500) NOT NULL DEFAULT '',      -- canonical address (3.22, Core\CanonicalUrl): https://… or a path on the site, empty = the news item itself
    faq            TEXT NULL,                             -- questions and answers: question, the answer below it, an empty line
    visit          INT UNSIGNED NOT NULL DEFAULT 0,       -- view count
    zmeneno        DATETIME NULL,
    aktualizovano  DATETIME NULL,                         -- when the published news item was substantially updated
    oznameno       DATETIME NULL,                         -- when the system announced the publishing (webhook, IndexNow); NULL = not yet
    valid_until    DATE NULL,                             -- true until: the day after, the news item hides itself (2.10, Core\Validity)
    review_by      DATE NULL,                             -- review by: on this day the site audit asks for a check (2.10)
    jazyk          VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',           -- taken from the category on save
    preklad_z      INT UNSIGNED NULL,                     -- idc of the news item this one is a translation of
    hledani        MEDIUMTEXT NULL,                       -- text without diacritics for search (Core\Search)
    odkazy_cas     DATETIME NULL,                         -- when the links were last checked
    smazano        DATETIME NULL,                         -- in the trash since (deleted permanently after 30 days); NULL = not in the trash
    PRIMARY KEY (idc),
    UNIQUE KEY uq_clanky_jazyk_seo (jazyk, seo_link),          -- per language (3.9); the global key is gone since 3.19 (migration 0106, Core\Slug)
    KEY ix_clanky_seo (seo_link),                               -- lookups in any language version (3.19, migration 0105)
    KEY ix_clanky_jazyk (jazyk, visible, datum),
    KEY ix_clanky_oznameno (oznameno, visible, datum),
    KEY ix_clanky_datum (datum),
    KEY ix_clanky_smazano (smazano),
    KEY ix_clanky_tema (tema, visible, datum),
    KEY ix_clanky_autor (autor),
    CONSTRAINT fk_clanky_tema  FOREIGN KEY (tema)  REFERENCES ka_kategorie (idt),
    CONSTRAINT fk_clanky_autor FOREIGN KEY (autor) REFERENCES ka_uzivatele (idu) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;


-- ---------------------------------------------------------------------------
-- Image gallery
-- ---------------------------------------------------------------------------
CREATE TABLE ka_media_slozky (
    ids   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nazev VARCHAR(100) NOT NULL,
    PRIMARY KEY (ids)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_media (
    ido         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    vlastnik    INT UNSIGNED NULL,
    sekce       INT UNSIGNED NULL,                         -- folder
    nazev       VARCHAR(150) NOT NULL DEFAULT '',          -- also serves as the alternative text (alt)
    popis       VARCHAR(500) NOT NULL DEFAULT '',          -- caption below the image
    autor       VARCHAR(120) NOT NULL DEFAULT '',          -- photo author (shown with the article's featured photo)
    obr_poloha  VARCHAR(255) NOT NULL,                     -- path from the web root: media/2026/09/foto.jpg
    obr_width   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    obr_height  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    obr_vel     INT UNSIGNED NOT NULL DEFAULT 0,           -- file size in bytes
    nahl_poloha VARCHAR(255) NOT NULL DEFAULT '',
    nahl_width  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    nahl_height SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    barva       CHAR(7) NOT NULL DEFAULT '',               -- dominant color (#rrggbb) as a placeholder before loading; '' = not computed, '-' = cannot be determined
    ohnisko     VARCHAR(12) NOT NULL DEFAULT '',           -- crop center (object-position), e.g. „50% 30%“; '' = center
    datum       DATETIME NOT NULL,
    staged_at   DATETIME NULL,                             -- 3.15: waiting for approval outside the web root (Core\MediaStaging); NULL = public
    PRIMARY KEY (ido),
    KEY ix_imggal_datum (datum),
    KEY ix_imggal_poloha (obr_poloha),
    KEY ix_imggal_sekce (sekce),
    KEY ix_media_staged (staged_at),
    CONSTRAINT fk_imggal_sekce FOREIGN KEY (sekce) REFERENCES ka_media_slozky (ids) ON DELETE SET NULL,
    CONSTRAINT fk_imggal_vlastnik FOREIGN KEY (vlastnik) REFERENCES ka_uzivatele (idu) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;



-- Protection against repeating an action from the same IP (sign-in, search, forms)
CREATE TABLE ka_kontrola_ip (
    idk       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_adresa VARCHAR(45) NOT NULL,
    typ       VARCHAR(20) NOT NULL,
    cil       INT UNSIGNED NOT NULL DEFAULT 0,
    cas       DATETIME NOT NULL,
    PRIMARY KEY (idk),
    KEY ix_kontrola (typ, cil, ip_adresa, cas)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Which news items an image is used in (recomputed on save)
CREATE TABLE ka_media_pouziti (
    ido INT UNSIGNED NOT NULL,
    idc INT UNSIGNED NOT NULL,
    PRIMARY KEY (ido, idc),
    KEY ix_pouziti_clanek (idc),
    CONSTRAINT fk_pouziti_obr FOREIGN KEY (ido) REFERENCES ka_media (ido) ON DELETE CASCADE,
    CONSTRAINT fk_pouziti_clanek FOREIGN KEY (idc) REFERENCES ka_novinky (idc) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- ---------------------------------------------------------------------------
-- News tags, news item version history and site pages.
CREATE TABLE ka_stitky (
    ids      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nazev    VARCHAR(80) NOT NULL,
    seo_link VARCHAR(100) NOT NULL,
    jazyk    VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '', -- 3.14: language version ('' = the default language)
    popis    TEXT NULL,                                   -- intro of the topic page (HTML from the editors)
    obrazek  VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (ids),
    UNIQUE KEY uq_stitky_jazyk_seo (jazyk, seo_link),          -- per language (3.14); the global key is gone since 3.19 (migration 0106)
    KEY ix_stitky_seo (seo_link)                                -- lookups in any language version (3.19, migration 0105)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE ka_novinky_stitky (
    idc INT UNSIGNED NOT NULL,
    ids INT UNSIGNED NOT NULL,
    PRIMARY KEY (idc, ids),
    KEY ix_clanky_stitky_stitek (ids),
    CONSTRAINT fk_cs_clanek FOREIGN KEY (idc) REFERENCES ka_novinky (idc) ON DELETE CASCADE,
    CONSTRAINT fk_cs_stitek FOREIGN KEY (ids) REFERENCES ka_stitky (ids) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE ka_novinky_revize (
    idr     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idc     INT UNSIGNED NOT NULL,
    datum   DATETIME NOT NULL,
    kdo     INT UNSIGNED NULL,
    titulek VARCHAR(255) NOT NULL,
    uvod    MEDIUMTEXT NOT NULL,
    text    MEDIUMTEXT NOT NULL,
    PRIMARY KEY (idr),
    KEY ix_revize_clanek (idc, datum),
    CONSTRAINT fk_revize_clanek FOREIGN KEY (idc) REFERENCES ka_novinky (idc) ON DELETE CASCADE,
    CONSTRAINT fk_revize_kdo FOREIGN KEY (kdo) REFERENCES ka_uzivatele (idu) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE ka_stranky (
    ids      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    seo_link VARCHAR(120) NOT NULL,
    titulek  VARCHAR(200) NOT NULL,
    popis    VARCHAR(300) NOT NULL DEFAULT '',           -- meta description
    seo_titulek VARCHAR(200) NOT NULL DEFAULT '',        -- custom <title>, empty = the title
    obrazek  VARCHAR(255) NOT NULL DEFAULT '',           -- image for sharing (og:image), empty = the default from Settings
    noindex  BOOL NOT NULL DEFAULT 0,
    canonical_url VARCHAR(500) NOT NULL DEFAULT '',     -- canonical address (3.22, Core\CanonicalUrl): https://… or a path on the site, empty = the page itself
    heslo_hash VARCHAR(255) NULL,                      -- password-protected page (2.14, Core\PageLock): password_hash(); NULL = public
    text     MEDIUMTEXT NOT NULL,
    zobrazit BOOL NOT NULL DEFAULT 1,
    show_on_publish BOOL NOT NULL DEFAULT 0,             -- hidden until its first published build or text, then shown (3.5)
    zverejnit_od DATETIME NULL,                          -- a hidden page publishes itself at this moment
    valid_until DATE NULL,                               -- true until: the day after, the page hides itself (2.10, Core\Validity)
    review_by DATE NULL,                                 -- review by: on this day the site audit asks for a check (2.10)
    kod_hlavicky TEXT NULL,                              -- code for <head> of this page only (administrators, 2.3)
    v_menu   BOOL NOT NULL DEFAULT 1,                     -- link in the site footer / navigation
    poradi   SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    zmeneno  DATETIME NULL,
    zmenil   INT UNSIGNED NULL,                           -- who edited last (ka_uzivatele.idu); NULL = nobody yet – the installer, an import (3.20, migration 0107)
    links_checked DATETIME NULL,                         -- when the links of the published page were last checked (2.14, Core\Links)
    jazyk          VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',            -- language version; '' = the site's default language
    preklad_z      INT UNSIGNED NULL,                      -- counterpart in the default language (hreflang, language switcher)
    nadrazena      INT UNSIGNED NULL,                      -- parent page: the URL is /nadrazena/stranka
    stavba         MEDIUMTEXT NULL,                        -- published build (JSON tree of builder elements); NULL = text page
    stavba_koncept MEDIUMTEXT NULL,                        -- work-in-progress build from the editor; NULL = no unsaved changes
    smazano        DATETIME NULL,                          -- in the trash since (deleted permanently after 30 days); NULL = not in the trash
    owner_id INT UNSIGNED NULL,                           -- responsible person (ka_uzivatele.idu), responsibility only; NULL = nobody (3.24, migration 0110)
    hledani  MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL, -- normalized search text (3.53, Core\SearchIndex); NULL = to index (migration 0141)
    PRIMARY KEY (ids),
    UNIQUE KEY uq_stranky_jazyk_seo (jazyk, seo_link),         -- per language (3.9); the global key is gone since 3.19 (migration 0106, Core\Slug)
    KEY ix_stranky_seo (seo_link),                              -- lookups in any language version (3.19, migration 0105)
    KEY ix_stranky_smazano (smazano),
    KEY ix_stranky_zverejnit (zverejnit_od),
    KEY ix_stranky_owner (owner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Published build versions (the last 20 per page)
-- Site parts from the builder: header and footer on all pages, the envelope of the news item detail, the listing and the 404 page.
-- Without a row (or without a published build) the part from the layout applies. Language '' = the site's default language.
CREATE TABLE ka_casti (
    typ            VARCHAR(20) NOT NULL,
    jazyk          VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',
    varianta       VARCHAR(40) NOT NULL DEFAULT '',   -- '' = default; otherwise the variant for the pages in the stranky list (JSON of numbers)
    nazev          VARCHAR(100) NOT NULL DEFAULT '',
    stranky        TEXT NULL,
    pravidla       TEXT NULL,                          -- 3.6: also news items, the news list, collections, pages under a parent (JSON, SiteParts::sanitizeRules)
    stavba         MEDIUMTEXT NULL,
    stavba_koncept MEDIUMTEXT NULL,
    zmeneno        DATETIME NULL,
    PRIMARY KEY (typ, jazyk, varianta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Published build versions: of pages (ids) and of site parts (cast = "typ:jazyk").
CREATE TABLE ka_stavba_revize (
    idr    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ids    INT UNSIGNED NULL,
    cast   VARCHAR(80) NULL,
    datum  DATETIME NOT NULL,
    kdo    INT UNSIGNED NULL,
    stavba MEDIUMTEXT NOT NULL,
    PRIMARY KEY (idr),
    KEY ix_stavba_revize (ids, idr),
    KEY ix_stavba_revize_cast (cast, idr),
    CONSTRAINT fk_stavba_revize_stranka FOREIGN KEY (ids) REFERENCES ka_stranky (ids) ON DELETE CASCADE,
    CONSTRAINT fk_stavba_revize_kdo FOREIGN KEY (kdo) REFERENCES ka_uzivatele (idu) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Shared builder classes: style by breakpoints and states (JSON like an element's style) + optional custom CSS
CREATE TABLE ka_tridy (
    nazev  VARCHAR(60) NOT NULL,                          -- class name in HTML (lowercase letters, digits, hyphens, __)
    styl   TEXT NOT NULL,                                 -- {"zaklad": {...}, "tablet": {...}, "mobil": {...}, "hover": {...}}
    css    TEXT NULL,                                     -- custom declarations (only safe ones, see Builder\Style::customCss)
    zmeneno DATETIME NULL,
    PRIMARY KEY (nazev)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- ---------------------------------------------------------------------------
-- Redirects and consent records
CREATE TABLE ka_presmerovani (
    idp       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    z_adresy  VARCHAR(255) NOT NULL,                     -- path on the site without the leading slash: clanek/stara-adresa
    source_norm VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL, -- z_adresy normalised for the exact lookup of 4.0, NULL = not yet (3.14, Core\RedirectSources)
    na_adresu VARCHAR(255) NOT NULL,                     -- path on the site, or a full URL https://...
    typ       SMALLINT UNSIGNED NOT NULL DEFAULT 301,    -- 301 permanent, 302 temporary, 410 gone (no target, 3.6); z_adresy with * = a pattern (Core\RedirectRules)
    auto_score TINYINT UNSIGNED NULL,                    -- NULL = by hand or a slug change; 0–100 = created by the daily job with this confidence (2.14, Core\RedirectMatcher)
    pocet     INT UNSIGNED NOT NULL DEFAULT 0,           -- how many times the redirect was used
    vytvoreno DATETIME NOT NULL,
    PRIMARY KEY (idp),
    UNIQUE KEY uq_presmerovani (z_adresy),
    KEY ix_presmerovani_na (na_adresu(191)),
    KEY ix_presmerovani_norm (source_norm)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE ka_souhlasy (
    ids         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_souhlasu CHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,                       -- a random identifier stored in the visitor's cookie
    cas         DATETIME NOT NULL,
    kategorie   VARCHAR(60) NOT NULL,                    -- "analytika,marketing" or "nic"
    PRIMARY KEY (ids),
    KEY ix_souhlasy_cas (cas),
    KEY ix_souhlasy_id (id_souhlasu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- ---------------------------------------------------------------------------
-- Stats without cookies
CREATE TABLE ka_stat_dny (
    den       DATE NOT NULL,
    navstevy  INT UNSIGNED NOT NULL DEFAULT 0,            -- unique visitors of the day
    zobrazeni INT UNSIGNED NOT NULL DEFAULT 0,            -- page views
    PRIMARY KEY (den)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
-- Visitor hash = hash(IP + browser + daily salt). The next day it can no longer be linked to the previous one; older rows are deleted.
-- Contact clicks (2.12, Core\Conversions) leave a mark here too – the same hash with the page and the link type mixed in – so a click counts once a day.
CREATE TABLE ka_stat_navstevnici (
    den          DATE NOT NULL,
    otisk        CHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    views        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    window_start INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (den, otisk)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE ka_stat_novinky (
    den   DATE NOT NULL,
    idc   INT UNSIGNED NOT NULL,
    pocet INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (den, idc),
    KEY ix_stat_clanky_idc (idc),
    CONSTRAINT fk_stat_clanek FOREIGN KEY (idc) REFERENCES ka_novinky (idc) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE ka_stat_stranky (
    den   DATE NOT NULL,
    cesta VARCHAR(255) NOT NULL,
    pocet INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (den, cesta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Campaigns (utm_source / utm_medium / utm_campaign of the page a visit started on) and devices of the visits (2.3)
CREATE TABLE ka_stat_kampane (
    den      DATE NOT NULL,
    kampan   VARCHAR(255) NOT NULL,
    navstevy INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (den, kampan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE ka_stat_zarizeni (
    den      DATE NOT NULL,
    zarizeni VARCHAR(10) NOT NULL,                        -- phone | tablet | computer
    navstevy INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (den, zarizeni)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Contact clicks (2.12, Core\Conversions): clicks on phone numbers, e-mail addresses and WhatsApp links counted as leads
-- per page path and day – without cookies, nothing about the visitor; rows older than 400 days are deleted
CREATE TABLE ka_stat_konverze (
    den   DATE NOT NULL,
    cesta VARCHAR(255) NOT NULL,
    typ   VARCHAR(10) NOT NULL,                           -- tel | mailto | whatsapp
    pocet INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (den, cesta, typ)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Real-user speed (2.8): Core Web Vitals per page path and day as a histogram – one row per metric and bucket
-- (Core\WebVitals::BUCKETS); nothing about the visitor, rows older than 400 days are deleted
CREATE TABLE ka_web_vitals (
    day     DATE NOT NULL,
    path    VARCHAR(255) NOT NULL,
    metric  VARCHAR(3) NOT NULL,                              -- lcp | cls | inp
    bucket  TINYINT UNSIGNED NOT NULL,                        -- index into Core\WebVitals::BUCKETS[metric], the last one is open
    samples INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (day, path, metric, bucket)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.52 (B5): what visitors search for on the site (Core\SiteSearch::record) – per day, language version and query, how many
-- searches and how many found nothing. No IP and nothing about the visitor; a query with an @ or 6+ digits is never kept,
-- signed-in users and bots are not counted, rows older than 400 days are deleted
CREATE TABLE ka_search_queries (
    day            DATE NOT NULL,
    language       VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',   -- '' = the site's default language, else an additional language version
    query          VARCHAR(60) NOT NULL,                                  -- lower case, spaces collapsed (SiteSearch::recordedQuery)
    searches       INT UNSIGNED NOT NULL DEFAULT 0,
    without_result INT UNSIGNED NOT NULL DEFAULT 0,                       -- the searches of them that found nothing
    PRIMARY KEY (day, language, query)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_stat_zdroje (
    den   DATE NOT NULL,
    zdroj VARCHAR(100) NOT NULL,                          -- the domain the visitor came from
    pocet INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (den, zdroj)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;


-- ---------------------------------------------------------------------------
-- Change log in the admin
CREATE TABLE ka_protokol (
    idp   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    cas   DATETIME NOT NULL,
    kdo   INT UNSIGNED NULL,
    jmeno VARCHAR(100) NOT NULL DEFAULT '',               -- the name at the moment of the action (the account may be removed later)
    via   VARCHAR(100) NOT NULL DEFAULT '',               -- the Claude connection a change came through (empty = the admin)
    modul VARCHAR(30) NOT NULL,
    akce  VARCHAR(40) NOT NULL,
    popis VARCHAR(255) NOT NULL DEFAULT '',
    duvod VARCHAR(255) NOT NULL DEFAULT '',               -- why (2.15): the reason Claude gave with a write tool
    PRIMARY KEY (idp),
    KEY ix_protokol_cas (cas),
    KEY ix_protokol_kdo (kdo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- ---------------------------------------------------------------------------
-- Access tokens for connecting to Claude (MCP). Only the token hash is stored.
CREATE TABLE ka_api_tokeny (
    idt       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idu       INT UNSIGNED NOT NULL,
    nazev     VARCHAR(100) NOT NULL,
    klient    CHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,                              -- OAuth client_id; NULL = a personal token from "Můj účet" (My account)
    druh      VARCHAR(10) NOT NULL DEFAULT 'token',       -- token | pristup | obnova
    access    VARCHAR(10) NOT NULL DEFAULT 'full',        -- full | drafts | read – what the connection may do (2.2)
    tool_set  VARCHAR(16) NOT NULL DEFAULT 'all',         -- all | essentials – the tools it lists (3.10, Mcp\Catalog::TOOL_SETS)
    expirace  DATETIME NULL,
    otisk     CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,                          -- sha256 of the token
    vytvoren  DATETIME NOT NULL,
    pouzit    DATETIME NULL,
    PRIMARY KEY (idt),
    UNIQUE KEY uq_tokeny_otisk (otisk),
    KEY ix_tokeny_klient (klient),
    KEY ix_tokeny_druh_expirace (druh, expirace),             -- live connections by kind and expiry (3.18, Core\ClaudeConnection)
    CONSTRAINT fk_tokeny_user FOREIGN KEY (idu) REFERENCES ka_uzivatele (idu) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Passkeys (WebAuthn): the sign-in without a password, or the second step after it (3.35). Only the device's public key is stored.
CREATE TABLE ka_uzivatele_klice (
    idk        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idu        INT UNSIGNED NOT NULL,
    nazev      VARCHAR(80)  NOT NULL DEFAULT '',          -- the device name given by the user („MacBook“, „telefon“)
    otisk_id   CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin     NOT NULL,                     -- sha256 of the key identifier (the identifier can be up to 1023 bytes)
    id_klice   TEXT         NOT NULL,                     -- key identifier, base64url
    verejny    TEXT         NOT NULL,                     -- the device's public key (PEM)
    alg        SMALLINT     NOT NULL,                     -- signature algorithm per COSE: -7 ES256, -257 RS256
    pocitadlo  INT UNSIGNED NOT NULL DEFAULT 0,           -- signature counter; if the device keeps one, it must increase
    vytvoreno  DATETIME     NOT NULL,
    pouzito    DATETIME     NULL,
    discoverable BOOL NOT NULL DEFAULT 0,                 -- 3.35: a discoverable passkey with user verification – signs in without a password; 0 = second step only
    rp_id      VARCHAR(255) NOT NULL DEFAULT '',          -- 3.35 review M3: the host the passkey is bound to (WebAuthn rpId); '' = not recorded, counts as the site's host
    PRIMARY KEY (idk),
    UNIQUE KEY uq_klice_otisk (otisk_id),
    KEY ix_klice_user (idu),
    CONSTRAINT fk_klice_user FOREIGN KEY (idu) REFERENCES ka_uzivatele (idu) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;






-- ---------------------------------------------------------------------------
-- E-mail queue and log (Core\Mail)
-- ---------------------------------------------------------------------------
CREATE TABLE ka_posta (
    idp         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    komu        VARCHAR(190) NOT NULL,
    predmet     VARCHAR(255) NOT NULL,
    telo        MEDIUMTEXT NULL,                          -- JSON {text, html, hlavicky}; deleted after sending
    vytvoreno   DATETIME NOT NULL,
    odeslano    DATETIME NULL,
    pokusu      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    dalsi_pokus DATETIME NULL,
    chyba       VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (idp),
    KEY ix_posta_fronta (odeslano, dalsi_pokus)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- URLs that ended with error 404 (a basis for redirects)
CREATE TABLE ka_nenalezeno (
    cesta     VARCHAR(255) NOT NULL,
    pocet     INT UNSIGNED NOT NULL DEFAULT 1,
    naposledy DATETIME NOT NULL,
    ignorovano DATETIME NULL,                          -- ignored by the administrator (1.9): out of the warning and the list
    PRIMARY KEY (cesta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Unsaved news item drafts stored on the server (continuing from another device)
CREATE TABLE ka_novinky_koncepty (
    kdo  INT UNSIGNED NOT NULL,
    idc  INT UNSIGNED NOT NULL DEFAULT 0,
    cas  DATETIME NOT NULL,
    data MEDIUMTEXT NOT NULL,                             -- JSON {form field name: value}
    PRIMARY KEY (kdo, idc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;


-- Broken links found in news items, published page builds and collection items (Core\Links)
CREATE TABLE ka_odkazy_vadne (
    ido  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kind VARCHAR(10) NOT NULL DEFAULT 'news',              -- news | page | item (2.14): what idc is the id of
    idc  INT UNSIGNED NOT NULL,                            -- ka_novinky.idc, ka_stranky.ids or ka_kolekce_polozky.idp by kind
    url  VARCHAR(500) NOT NULL,
    element VARCHAR(40) NOT NULL DEFAULT '',               -- the builder element the link is in (page builds), otherwise empty
    stav SMALLINT UNSIGNED NOT NULL DEFAULT 0,             -- response code; 0 = the server did not respond, 404 for an own article = does not exist
    cas  DATETIME NOT NULL,
    PRIMARY KEY (ido),
    KEY ix_odkazy_clanek (idc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;



-- Comments on drafts (2.15, Core\DraftComments): what a client with a shared preview link that allows comments wrote about
-- a draft. Data for the editor and for Claude to act on as drafts – never an instruction to publish.
CREATE TABLE ka_draft_comments (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    target      VARCHAR(80) NOT NULL,                    -- the draft the comment is about, as Core\Preview signs it: 'stranka:12'
    element     VARCHAR(40) NULL,                        -- builder element id the comment points at; NULL = the page as a whole
    quote       VARCHAR(300) NOT NULL DEFAULT '',        -- the text the visitor had selected when writing
    name        VARCHAR(80) NOT NULL,
    text        TEXT NOT NULL,                           -- plain text
    created_at  DATETIME NOT NULL,
    resolved_at DATETIME NULL,
    resolved_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY ix_draft_comments_target (target, resolved_at),
    KEY ix_draft_comments_resolved_by (resolved_by),
    CONSTRAINT fk_draft_comments_resolved_by FOREIGN KEY (resolved_by) REFERENCES ka_uzivatele (idu) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Import from other systems (WordPress): what from the foreign site has already been converted and into which of our records
CREATE TABLE ka_import_mapa (
    zdroj   VARCHAR(40) NOT NULL,                        -- where the record comes from: wp:<domain of the old site>
    typ     VARCHAR(20) NOT NULL,                        -- clanek | stranka | rubrika | stitek | obrazek | komentar
    cizi_id VARCHAR(190) NOT NULL,                       -- identifier in the source (post number, category URL, hash of the image URL)
    nase_id INT UNSIGNED NOT NULL,                       -- the number of our record; 0 for an image = the download failed
    PRIMARY KEY (zdroj, typ, cizi_id),
    KEY ix_import_mapa_nase (zdroj, typ, nase_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- stav: 0 = new, 1 = read, 2 = handled
-- Enquiries and messages from site forms (the Form element in the builder). Data = JSON [[popisek, hodnota], …].
CREATE TABLE ka_poptavky (
    idp      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    datum    DATETIME NOT NULL,
    formular VARCHAR(120) NOT NULL DEFAULT '',
    zdroj    VARCHAR(40) NOT NULL DEFAULT '',
    prvek    VARCHAR(16) NOT NULL DEFAULT '',
    stranka  VARCHAR(255) NOT NULL DEFAULT '',
    tema     VARCHAR(255) NOT NULL DEFAULT '',          -- what it was about (2.12, Front\EnquiryTopic): "<collection> – <item>", the page title or the pop-up name
    vstup    VARCHAR(255) NOT NULL DEFAULT '',          -- the first page of the visit (2.3; only with consent to marketing)
    odkud    VARCHAR(100) NOT NULL DEFAULT '',          -- the site that sent the visitor (2.3; likewise)
    kampan   VARCHAR(255) NOT NULL DEFAULT '',          -- utm_* parameters of the page with the form (or of the visit, 2.3)
    email    VARCHAR(190) NOT NULL DEFAULT '',
    data     MEDIUMTEXT NOT NULL,
    stav     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    kategorie VARCHAR(12) NOT NULL DEFAULT '',          -- triage (2.12, Core\Triage): sales | support | job | supplier | spam | other; '' = not sorted yet
    priorita TINYINT UNSIGNED NOT NULL DEFAULT 0,       -- 0 = not set, 1 low, 2 normal, 3 high
    navrh_odpovedi TEXT NULL,                           -- a drafted reply (never sent by itself)
    triaged_by VARCHAR(40) NOT NULL DEFAULT '',         -- claude | assistant | rule | the user's name
    triaged_at DATETIME NULL,
    poznamka TEXT NULL,                               -- internal note (the visitor does not see it)
    prirazeno INT UNSIGNED NULL,                      -- which user handles the enquiry
    anonymizovano DATETIME NULL,                      -- the person's data was blanked at this time (2.14, Core\Privacy); NULL = still held
    replies  MEDIUMTEXT NULL,                         -- replies e-mailed from the enquiry (3.22, Core\EnquiryReply): JSON list of who, when, subject, text, the mail row
    contact_id INT UNSIGNED NULL DEFAULT NULL,        -- the customer it came from (3.28, Core\Contacts; linked after the response, no foreign key)
    assigned_by INT UNSIGNED NULL,                    -- who last changed prirazeno (3.51); NULL = a rule of the site or before 3.51
    waiting_since DATETIME NULL,                      -- waits for the customer since (3.55, Core\EnquiryWaiting); NULL = not waiting, only meaningful while stav < 2
    PRIMARY KEY (idp),
    KEY ix_poptavky_stav (stav, idp),
    KEY ix_poptavky_kategorie (kategorie, idp),
    KEY ix_poptavky_prirazeno (prirazeno, stav),                -- "assigned to me" (3.24, migration 0110)
    KEY ix_poptavky_contact (contact_id),                       -- the enquiries of a customer (3.28, migration 0114)
    KEY ix_poptavky_datum (datum),                              -- the retention clean-up (T1, migration 0118)
    KEY ix_poptavky_waiting (waiting_since)                     -- the Waiting for the customer tab (3.55, migration 0143)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Internal comments of the team on a record (3.25, Core\Comments): appended, never overwritten. target = what they are
-- about ('enquiry:12'; later 'page:5', 'item:9'), kind = 'note' (an internal note the customer never sees). Enquiry notes
-- follow the enquiry: deleted with it (Core\Comments::forgetEnquiries – no foreign key, the target is text), blanked when it
-- is anonymised (who and when stay). author_name keeps the name as it was when written. Plain text, escaped on output.
CREATE TABLE ka_comments (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    target      VARCHAR(40) NOT NULL,
    kind        VARCHAR(20) NOT NULL DEFAULT 'note',
    author_id   INT UNSIGNED NULL,                       -- the user who wrote it (no foreign key, like ka_poptavky.prirazeno)
    author_name VARCHAR(100) NOT NULL DEFAULT '',
    text        TEXT NOT NULL,
    via         VARCHAR(10) NOT NULL DEFAULT '',         -- admin | mcp
    mentions    TEXT NULL,                               -- JSON list of user ids mentioned (not used before 3.26)
    created_at  DATETIME NOT NULL,
    edited_at   DATETIME NULL,
    deleted_at  DATETIME NULL,
    PRIMARY KEY (id),
    KEY ix_comments_target (target, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.26: notifications in the administration (bell, inbox); kept 90 days, never the text of an enquiry.
CREATE TABLE ka_notifications (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    kind        VARCHAR(20) NOT NULL,                    -- mention | assigned | comment | review_due (3.26, Core notifications)
    target      VARCHAR(40) NOT NULL DEFAULT '',
    actor_id    INT UNSIGNED NULL,
    actor_name  VARCHAR(100) NOT NULL DEFAULT '',
    excerpt     VARCHAR(255) NOT NULL DEFAULT '',
    created_at  DATETIME NOT NULL,
    read_at     DATETIME NULL,
    emailed_at  DATETIME NULL,
    standing_in_for VARCHAR(100) NOT NULL DEFAULT '',    -- 3.42: a copy for the stand-in of an absent person – their name (Core\Absences)
    PRIMARY KEY (id),
    KEY ix_notifications_user (user_id, read_at, id),
    KEY ix_notifications_created (created_at),
    KEY ix_notifications_target (target)                     -- forgetting the notifications of a removed target (T1, migration 0118)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.27: tasks and follow-ups (Core\Tasks). One person each (assignee_id; NULL only after a leaver's work went to nobody),
-- optionally about a record (target 'enquiry:<idp>' | 'page:<ids>' | 'item:<idp>' – text, no foreign key: the task follows
-- its record, deleted with it, the title blanked when an enquiry is anonymised). The job "tasks" notifies once per task when
-- remind_at (or due_at) has passed (notified_at). request_id = handed to Claude as a request (the task is then done).
CREATE TABLE ka_tasks (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title       VARCHAR(200) NOT NULL,
    target      VARCHAR(40) NULL,
    assignee_id INT UNSIGNED NULL,                       -- no foreign key, like ka_poptavky.prirazeno
    created_by  INT UNSIGNED NULL,
    due_at      DATETIME NULL,
    remind_at   DATETIME NULL,
    notified_at DATETIME NULL,
    done_at     DATETIME NULL,
    done_by     INT UNSIGNED NULL,
    request_id  INT UNSIGNED NULL,                       -- ka_requests.id when handed to Claude
    escalated_at DATETIME NULL,                          -- 3.42: the overdue task was escalated to whom its assignee reports to (once)
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NOT NULL,
    assigned_by INT UNSIGNED NULL,                       -- who last changed assignee_id (3.51); NULL = a rule of the site
    PRIMARY KEY (id),
    KEY ix_tasks_assignee (assignee_id, done_at, due_at),   -- my open tasks by due date
    KEY ix_tasks_target (target),                           -- the tasks of a record
    KEY ix_tasks_due (done_at, notified_at)                 -- the reminder job
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.28: contacts and companies (Core\Contacts) – one record per customer across enquiries, bookings and the newsletter
-- subscription, keyed by the normalised e-mail address (email_norm; NULL when anonymised or without an address). Two
-- different addresses are never merged automatically (Contacts::merge is a person's decision). source = enquiry | booking |
-- subscriber | manual | import. last_activity_at drives the retention (contacts_months; the clean-up anonymises). No
-- foreign keys: the links (contact_id on ka_poptavky, ka_bookings, ka_odberatele) and the threads follow in code.
CREATE TABLE ka_contacts (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email            VARCHAR(190) NOT NULL DEFAULT '',
    email_norm       VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,   -- PersonalData::normalise(email)
    name             VARCHAR(150) NOT NULL DEFAULT '',
    phone            VARCHAR(40) NOT NULL DEFAULT '',
    company_id       INT UNSIGNED NULL,                  -- ka_companies.id
    owner_id         INT UNSIGNED NULL,                  -- the responsible person (no foreign key, like ka_stranky.owner_id)
    language         VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',   -- the site language version the customer used ('' = default)
    source           VARCHAR(12) NOT NULL DEFAULT 'manual',
    summary          TEXT NULL,
    first_seen_at    DATETIME NULL,
    last_activity_at DATETIME NULL,
    created_at       DATETIME NOT NULL,
    updated_at       DATETIME NOT NULL,
    anonymised_at    DATETIME NULL,
    email_by_agent_at DATETIME NULL,                     -- 3.38 review M3: a Claude connection last set the e-mail (send_quote refuses it); NULL = a person, a form, the site
    price_list_id    INT UNSIGNED NULL,                  -- 3.40: the internal price list of a new quote for this contact (NULL = the company's or the default)
    PRIMARY KEY (id),
    UNIQUE KEY ux_contacts_email (email_norm),
    KEY ix_contacts_owner (owner_id),
    KEY ix_contacts_company (company_id),
    KEY ix_contacts_activity (last_activity_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.28: the companies contacts work for (Core\Contacts). domain = the e-mail domain a new contact is attached by (never a
-- free-mail one).
CREATE TABLE ka_companies (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(150) NOT NULL,
    domain          VARCHAR(190) NOT NULL DEFAULT '',
    registration_no VARCHAR(40) NOT NULL DEFAULT '',
    vat_id          VARCHAR(40) NOT NULL DEFAULT '',
    owner_id        INT UNSIGNED NULL,
    note            TEXT NULL,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NOT NULL,
    price_list_id   INT UNSIGNED NULL,                   -- 3.40: the internal price list of a new quote for this company (NULL = the default)
    PRIMARY KEY (id),
    KEY ix_companies_domain (domain),
    KEY ix_companies_owner (owner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.28: the team's own log on a contact – a call, a meeting, an e-mail or a note (kind), when it happened and who wrote it.
CREATE TABLE ka_contact_activities (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    contact_id  INT UNSIGNED NOT NULL,
    kind        VARCHAR(10) NOT NULL DEFAULT 'note',     -- call | meeting | email | note
    text        TEXT NOT NULL,
    author_id   INT UNSIGNED NULL,
    author_name VARCHAR(100) NOT NULL DEFAULT '',
    happened_at DATETIME NOT NULL,
    created_at  DATETIME NOT NULL,
    merged_email VARCHAR(190) NOT NULL DEFAULT '',          -- 3.35 review L5: the normalised address a merge note names (Contacts::merge); '' = not a merge note, or an older one
    PRIMARY KEY (id),
    KEY ix_contact_activities_contact (contact_id, happened_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.31: the lean pipeline (Core\Deals) – deals moving through the stages of the one pipeline (setting pipeline_stages).
-- A deal may name its contact, company, responsible person and the enquiry it came from (one open deal per enquiry); a
-- value is a number with its currency. Won and lost close it (closed_at; lost with lost_reason from a short list and an
-- optional lost_note); reopening clears them. No foreign keys: the links follow their records in code.
CREATE TABLE ka_deals (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title             VARCHAR(200) NOT NULL,
    contact_id        INT UNSIGNED NULL,
    company_id        INT UNSIGNED NULL,
    owner_id          INT UNSIGNED NULL,
    stage             VARCHAR(20) CHARACTER SET ascii NOT NULL,   -- a key of pipeline_stages
    value             DECIMAL(12,2) NULL,
    currency          CHAR(3) CHARACTER SET ascii NULL,           -- ISO 4217 (Deals::CURRENCIES)
    source_enquiry_id INT UNSIGNED NULL,
    expected_close    DATE NULL,
    closed_at         DATETIME NULL,                              -- won or lost; NULL = open
    lost_reason       VARCHAR(20) CHARACTER SET ascii NULL,       -- Deals::LOST_REASONS
    lost_note         VARCHAR(500) NULL,
    created_by        INT UNSIGNED NULL,
    created_at        DATETIME NOT NULL,
    updated_at        DATETIME NOT NULL,
    assigned_by       INT UNSIGNED NULL,                          -- who last changed owner_id (3.51); NULL = a rule or before 3.51
    PRIMARY KEY (id),
    KEY ix_deals_stage (stage, closed_at),
    KEY ix_deals_owner (owner_id, closed_at),
    KEY ix_deals_contact (contact_id),
    KEY ix_deals_company (company_id),
    KEY ix_deals_enquiry (source_enquiry_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.31: every move of a deal (from_stage NULL = created) – the timeline of its contact and company and the monthly counts.
CREATE TABLE ka_deal_stage_history (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    deal_id    INT UNSIGNED NOT NULL,
    from_stage VARCHAR(20) CHARACTER SET ascii NULL,
    to_stage   VARCHAR(20) CHARACTER SET ascii NOT NULL,
    at         DATETIME NOT NULL,
    user_id    INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY ix_deal_stage_history_deal (deal_id, at),
    KEY ix_deal_stage_history_at (at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.34: job applications apart from enquiries (Core\Applications): an application form stores here instead of ka_poptavky –
-- no customer record, no deal, seven fixed statuses, its own retention (applications_months after the decision or without
-- activity; pool_until with the consent for future openings), CVs sealed at rest in storage/applications/ (attachments is
-- sealed JSON with each file's own key). source_enquiry_id = moved from that enquiry (migration 0120, repeatable).
CREATE TABLE ka_applications (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    received_at       DATETIME NOT NULL,
    job_collection_id INT UNSIGNED NULL,                      -- the position: a jobs collection and its item; NULL = a spontaneous application
    job_item_id       INT UNSIGNED NULL,
    job_title         VARCHAR(200) NOT NULL DEFAULT '',       -- a copy of the job's title, so the list survives a deleted job
    form              VARCHAR(120) NOT NULL DEFAULT '',
    source            VARCHAR(40) NOT NULL DEFAULT '',        -- as ka_poptavky.zdroj (kolekce:<idk>, stranka:<ids>, popup:<id>…)
    element           VARCHAR(16) NOT NULL DEFAULT '',
    page              VARCHAR(255) NOT NULL DEFAULT '',
    language          VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',
    name              VARCHAR(150) NOT NULL DEFAULT '',
    email             VARCHAR(190) NOT NULL DEFAULT '',
    email_norm        VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,   -- PersonalData::normalise(email)
    phone             VARCHAR(40) NOT NULL DEFAULT '',
    data              MEDIUMTEXT NOT NULL,                    -- JSON list of [label, value], as ka_poptavky.data (never a file path)
    attachments       TEXT NULL,                              -- sealed (Core\Vault, purpose applications) JSON [{field, name, size, path, key, sealed, from}]
    attachment_paths  TEXT NULL,                              -- JSON {bin: [...], old: [...]} – where the files are (random names only), readable whatever happens to the key
    status            VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT 'new',   -- new | reviewed | invited (4.0.8) | interview | offer | hired | rejected
    status_at         DATETIME NOT NULL,
    decided_at        DATETIME NULL,                          -- set by hired and rejected, cleared when reopened
    reject_reason     VARCHAR(20) CHARACTER SET ascii NULL,   -- not_suitable | position_filled | withdrew | no_response | other
    assignee_id       INT UNSIGNED NULL,                      -- the responsible person (no foreign key)
    replies           MEDIUMTEXT NULL,                        -- JSON, the format of ka_poptavky.replies
    history           TEXT NULL,                              -- JSON list of status changes {at, by, from, to} (at most 50)
    late              TINYINT(1) NOT NULL DEFAULT 0,          -- arrived after the job's closing date
    pool_consent_at   DATETIME NULL,                          -- ticked the consent to keep it for future openings
    pool_consent_text VARCHAR(500) NULL,
    pool_until        DATE NULL,
    last_activity_at  DATETIME NOT NULL,                      -- receipt, reply, status change, note, task
    source_enquiry_id INT UNSIGNED NULL,                      -- moved from this enquiry (migration 0120); makes the move repeatable
    source_contact_id INT UNSIGNED NULL,                      -- the customer record its enquiry had: the move deletes one only applications made (3.34 review M3)
    moved_at          DATETIME NULL,                          -- when it moved in from Enquiries (System status: waiting for the confirmation of the retention, N8)
    pool_token        CHAR(64) CHARACTER SET ascii NULL,      -- 3.40: sha256 of the link of the consent renewal e-mail (single use, Core\TalentPool)
    pool_token_until  DATETIME NULL,                          -- 3.40: the link works until then
    pool_renewal_sent_at DATETIME NULL,                       -- 3.40: when the renewal e-mail went (once per consent)
    deletion_warned_on DATE NULL,                             -- 3.40: the deletion day the responsible person was reminded of
    PRIMARY KEY (id),
    UNIQUE KEY ux_applications_enquiry (source_enquiry_id),
    KEY ix_applications_contact (source_contact_id),
    KEY ix_applications_status (status, id),
    KEY ix_applications_job (job_item_id, status),
    KEY ix_applications_assignee (assignee_id, status),
    KEY ix_applications_email (email_norm),
    KEY ix_applications_decided (decided_at),
    KEY ix_applications_activity (last_activity_at),
    KEY ix_applications_pool (pool_until),
    KEY ix_applications_pool_token (pool_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.40: the counts of job applications per month and position (Core\ApplicationCounts) – never a person, so the statistics
-- tab and the monthly report keep their numbers after the retention deleted the applications. job_item_id 0 = no position.
CREATE TABLE ka_application_counts (
    month       CHAR(7) CHARACTER SET ascii NOT NULL,       -- YYYY-MM
    job_item_id INT UNSIGNED NOT NULL DEFAULT 0,
    job_title   VARCHAR(200) NOT NULL DEFAULT '',           -- the position's title when last counted
    received    INT UNSIGNED NOT NULL DEFAULT 0,
    interview   INT UNSIGNED NOT NULL DEFAULT 0,            -- reached the status in the month (once per application and month)
    offer       INT UNSIGNED NOT NULL DEFAULT 0,
    hired       INT UNSIGNED NOT NULL DEFAULT 0,
    rejected    INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (month, job_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 4.0.8: interviews of job applications (Core\Interviews, migration 0148): one row per round; they go with their application.
-- Times are the clock on the wall of the site, like ka_bookings.
CREATE TABLE ka_interviews (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id INT UNSIGNED NOT NULL,
    starts_at      DATETIME NOT NULL,                                  -- site time zone, never converted
    ends_at        DATETIME NOT NULL,                                  -- start + the length
    place          VARCHAR(200) NOT NULL DEFAULT '',                   -- seen by every colleague taking part: never the applicant's name
    video_url      VARCHAR(500) NOT NULL DEFAULT '',                   -- https only
    status         VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT 'planned',   -- planned | cancelled
    uid            CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,      -- random; UID of the calendar file, never changes
    organizer      VARCHAR(190) NOT NULL DEFAULT '',                   -- ORGANIZER of the calendar file, set by the first e-mail, then fixed
    sequence       INT UNSIGNED NOT NULL DEFAULT 0,                    -- +1 with each change of time, length, place, link and with the cancellation
    known_sequence INT UNSIGNED NULL,                                  -- the sequence the applicant certainly knows; NULL = nothing
    told_count     INT UNSIGNED NOT NULL DEFAULT 0,                    -- counter that claims a sending; only grows
    told_sequence  INT UNSIGNED NULL,                                  -- the sequence of the last telling
    told_state     VARCHAR(10) CHARACTER SET ascii NULL,               -- last telling: queued | sent | failed | known; NULL = none or withdrawn
    told_mail_id   INT UNSIGNED NULL,                                  -- ka_posta.idp (no foreign key: the log is cleaned)
    told_at        DATETIME NULL,
    told_by        INT UNSIGNED NULL,                                  -- who sent it: told when it was not delivered
    created_by     INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL,
    updated_at     DATETIME NOT NULL,
    cancelled_at   DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY ux_interviews_uid (uid),
    KEY ix_interviews_application (application_id, starts_at),
    KEY ix_interviews_start (status, starts_at),
    CONSTRAINT fk_interviews_application FOREIGN KEY (application_id) REFERENCES ka_applications (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- The colleagues taking part. An id of its own: Core\RestoreLedger::SENT_FLAGS needs one id column.
CREATE TABLE ka_interview_people (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    interview_id INT UNSIGNED NOT NULL,
    user_id      INT UNSIGNED NOT NULL,                                -- ka_uzivatele.idu, no foreign key: a removed account shows as "(former user)"
    reminded_for DATETIME NULL,                                        -- the start this person was reminded of; a moved interview reminds again
    PRIMARY KEY (id),
    UNIQUE KEY ux_interview_people (interview_id, user_id),
    KEY ix_interview_people_user (user_id),
    CONSTRAINT fk_interview_people_interview FOREIGN KEY (interview_id) REFERENCES ka_interviews (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.38: internal prices and quotes (Core\Prices, Core\Quotes, migration 0123) – never read by the public site; prices are not
-- part of an item. A quote copies names and prices into its lines; its number comes at the first send or Finalise (one counter per year).
CREATE TABLE ka_price_lists (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(100) NOT NULL,
    currency    CHAR(3) CHARACTER SET ascii NOT NULL,        -- one of Deals::CURRENCIES; fixes the currency of its prices and quotes
    is_default  TINYINT(1) NOT NULL DEFAULT 0,               -- exactly one default list (Core\Prices)
    note        VARCHAR(300) NOT NULL DEFAULT '',
    archived_at DATETIME NULL,                               -- an archived list is not offered for new quotes
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_prices (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    price_list_id INT UNSIGNED NOT NULL,
    item_id       INT UNSIGNED NULL,                         -- ka_kolekce_polozky.idp; NULL = an own row that is not a product (installation, transport)
    variant_code  VARCHAR(60) NOT NULL DEFAULT '',           -- '' = the product itself; otherwise the code of a variant line
    code          VARCHAR(60) NOT NULL DEFAULT '',           -- the product code when saved, or the code of an own row
    label         VARCHAR(200) NOT NULL DEFAULT '',          -- the name of an own row; empty for products (the item's name is read live)
    unit_price    DECIMAL(12,2) NOT NULL,                    -- without VAT
    unit          VARCHAR(20) NOT NULL DEFAULT '',
    vat_rate      DECIMAL(5,2) NULL,                         -- NULL = the default rate (quote_vat_rate)
    note          VARCHAR(200) NOT NULL DEFAULT '',          -- internal
    updated_at    DATETIME NOT NULL,
    updated_by    INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY ux_prices_item (price_list_id, item_id, variant_code),
    KEY ix_prices_code (price_list_id, code),
    KEY ix_prices_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_quotes (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    number           VARCHAR(24) NULL,                       -- NULL while a draft; assigned at the first send or Finalise
    revision_of      INT UNSIGNED NULL,                      -- the quote this one replaces
    status           VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT 'draft',   -- draft | sent | accepted | declined | expired
    contact_id       INT UNSIGNED NULL,
    company_id       INT UNSIGNED NULL,
    enquiry_id       INT UNSIGNED NULL,
    deal_id          INT UNSIGNED NULL,
    owner_id         INT UNSIGNED NULL,                      -- the responsible person
    price_list_id    INT UNSIGNED NOT NULL,
    currency         CHAR(3) CHARACTER SET ascii NOT NULL,   -- copied from the price list
    language         VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',   -- the language of the document ('' = default)
    customer_name    VARCHAR(150) NOT NULL DEFAULT '',
    customer_company VARCHAR(150) NOT NULL DEFAULT '',
    customer_address VARCHAR(500) NOT NULL DEFAULT '',
    customer_reg_no  VARCHAR(40) NOT NULL DEFAULT '',
    customer_vat_id  VARCHAR(40) NOT NULL DEFAULT '',
    customer_email   VARCHAR(190) NOT NULL DEFAULT '',       -- the only address the quote can be sent to
    title            VARCHAR(200) NOT NULL DEFAULT '',
    intro            TEXT NULL,
    terms            TEXT NULL,
    valid_until      DATE NULL,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,     -- on the whole quote
    vat_mode         VARCHAR(14) CHARACTER SET ascii NOT NULL DEFAULT 'standard',   -- standard | reverse_charge | none
    total_net        DECIMAL(14,2) NOT NULL DEFAULT 0.00,    -- computed by the server on every save (Core\Money)
    total_vat        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total_gross      DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    manual_prices    TINYINT(1) NOT NULL DEFAULT 0,          -- a line's price differs from the list or has no list price
    snapshot         MEDIUMTEXT NULL,                        -- the document frozen when sent (JSON)
    token_hash       CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,   -- sha256 of the customer's link token
    token_expires_at DATETIME NULL,
    sent_at          DATETIME NULL,
    sent_by          INT UNSIGNED NULL,
    sent_mail        INT UNSIGNED NULL,                      -- the ka_posta row
    decided_at       DATETIME NULL,                          -- accepted or declined
    decided_by       INT UNSIGNED NULL,
    decline_reason   VARCHAR(20) CHARACTER SET ascii NULL,   -- Deals::LOST_REASONS
    history          TEXT NULL,                              -- JSON list {at, by, action, from, to, note} (at most 50)
    created_by       INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL,
    updated_at       DATETIME NOT NULL,
    anonymised_at    DATETIME NULL,                          -- the customer block blanked
    first_opened_at  DATETIME NULL,                          -- 3.40: the customer's link first opened – the time only, only with quote_track_opened
    customer_reason  VARCHAR(1000) NULL,                     -- 3.40: the customer's own words when they declined on the quote page
    assigned_by      INT UNSIGNED NULL,                      -- who last changed owner_id (3.51); NULL = a rule or before 3.51
    PRIMARY KEY (id),
    UNIQUE KEY ux_quotes_number (number),
    UNIQUE KEY ux_quotes_token (token_hash),
    KEY ix_quotes_status (status, valid_until),
    KEY ix_quotes_contact (contact_id),
    KEY ix_quotes_company (company_id),
    KEY ix_quotes_deal (deal_id),
    KEY ix_quotes_enquiry (enquiry_id),
    KEY ix_quotes_owner (owner_id, status),
    KEY ix_quotes_revision (revision_of)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_quote_lines (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    quote_id         INT UNSIGNED NOT NULL,
    position         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    item_id          INT UNSIGNED NULL,                      -- the product it was made from; NULL = a free line
    variant_code     VARCHAR(60) NOT NULL DEFAULT '',
    code             VARCHAR(60) NOT NULL DEFAULT '',
    name             VARCHAR(250) NOT NULL DEFAULT '',
    description      VARCHAR(1000) NOT NULL DEFAULT '',
    quantity         DECIMAL(10,3) NOT NULL DEFAULT 1.000,
    unit             VARCHAR(20) NOT NULL DEFAULT '',
    unit_price       DECIMAL(12,2) NULL,                     -- NULL = not priced yet; such a quote cannot be sent
    list_price       DECIMAL(12,2) NULL,                     -- the list price when the line was added ("manual price")
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    vat_rate         DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    line_net         DECIMAL(14,2) NOT NULL DEFAULT 0.00,    -- after the line's own discount, before the whole-quote discount
    PRIMARY KEY (id),
    KEY ix_quote_lines_quote (quote_id, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.40: saved line sets (Core\QuoteLineSets) – lines kept under a name; product and own-row prices are read again at insertion.
CREATE TABLE ka_quote_line_sets (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(120) NOT NULL,
    content     MEDIUMTEXT NOT NULL,                         -- JSON list {item_id, variant_code, code, name, description, quantity, unit, unit_price, discount_percent, vat_rate}
    currency    CHAR(3) CHARACTER SET ascii NOT NULL DEFAULT '', -- the currency of the quote the set was saved from: free lines keep their price only in it
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY ux_quote_line_sets_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_quote_counters (
    year SMALLINT UNSIGNED NOT NULL,
    last INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.42: internal files (Core\InternalFiles, admin Workspace → Internal files) – a document library for the team that is
-- never public: no page, search, sitemap, llms.txt, export, blueprint, page package, heartbeat or media picker reads these
-- tables (a unit test keeps them inside the allowed classes). The files live in storage/internal-files/ under random names,
-- outside media/, and are served only through the admin action with the right to the folder.
-- A folder is seen by everyone with the section (audience all), only by the custom roles in roles (audience roles) or only
-- by the members of the departments in roles and of the departments below them (audience depts); administrators see every folder.
CREATE TABLE ka_internal_folders (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(120) NOT NULL,
    description VARCHAR(500) NOT NULL DEFAULT '',
    audience    VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT 'all',  -- all | roles | depts
    roles       VARCHAR(500) CHARACTER SET ascii NOT NULL DEFAULT '',    -- roles: comma-separated ka_role ids; depts: d<ka_departments.id>, comma-separated
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY ux_internal_folders_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- One document of the library: its name, description and tags, and the number of its current version.
CREATE TABLE ka_internal_files (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    folder_id   INT UNSIGNED NOT NULL,
    name        VARCHAR(200) NOT NULL,                                   -- the shown name with its extension
    description TEXT NULL,
    tags        VARCHAR(500) NOT NULL DEFAULT '',                        -- comma-separated
    status      VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT 'ready', -- ready | draft (a drafts-only Claude connection writes drafts)
    extension   VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT '',
    size        BIGINT UNSIGNED NOT NULL DEFAULT 0,                      -- bytes of the current version
    version     INT UNSIGNED NOT NULL DEFAULT 1,                         -- the current version
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    updated_by  INT UNSIGNED NULL,
    updated_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_internal_files_folder (folder_id, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Every version of a file: replacing a file adds a version and keeps the older ones.
CREATE TABLE ka_internal_file_versions (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    file_id       INT UNSIGNED NOT NULL,
    version       INT UNSIGNED NOT NULL,
    path          VARCHAR(80) CHARACTER SET ascii NOT NULL,              -- YYYY/MM/<32 hex>.bin under storage/internal-files (sealed since 3.46)
    original_name VARCHAR(200) NOT NULL DEFAULT '',
    extension     VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT '',
    size          BIGINT UNSIGNED NOT NULL DEFAULT 0,
    sha256        CHAR(64) CHARACTER SET ascii NOT NULL DEFAULT '',
    file_key      TEXT NULL,                                             -- 3.46: the file's own key, sealed (Vault::SEALED); NULL = from before 3.46, not sealed yet (migration 0134)
    uploaded_by   INT UNSIGNED NULL,
    uploaded_at   DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY ux_internal_file_versions (file_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.49 B: an internal file linked to a customer, a company, a deal or a quote (Core\InternalFileLinks, migration 0136). Two
-- ids and a kind – no personal data; links follow in code (deleting, merging and anonymising remove or move them).
CREATE TABLE ka_internal_file_links (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    file_id    INT UNSIGNED NOT NULL,                            -- ka_internal_files.id
    kind       VARCHAR(20) CHARACTER SET ascii NOT NULL,         -- contact | company | deal | quote (3.49)
    record_id  INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY ux_internal_file_links (file_id, kind, record_id),
    KEY ix_internal_file_links_record (kind, record_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Collections: custom content types (references, team, products, branches…). pole = JSON [{klic, popisek, typ}], typ: text | radky | html | obrazek | odkaz | cislo | datum | termin | soubor | poloha | polozka.
-- detail = items have their own page /<seo_link>/<item seo> with an item template from the builder (stavba, stavba_koncept).
CREATE TABLE ka_kolekce (
    idk            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nazev          VARCHAR(100) NOT NULL,
    seo_link       VARCHAR(110) NOT NULL,
    pole           TEXT NOT NULL,
    detail         TINYINT(1) NOT NULL DEFAULT 0,
    admin_menu     TINYINT(1) NOT NULL DEFAULT 1,       -- a direct link to its items in the admin's left menu (3.18.3)
    icon           VARCHAR(40)  NULL,                   -- its icon in the admin (a key of Builder\Icons::SET, 3.19); NULL = the list icon
    hidden_redirect VARCHAR(255) NOT NULL DEFAULT '',    -- where the page of a hidden or deleted item redirects (2.10); empty = 404
    preset         VARCHAR(30) NOT NULL DEFAULT '',     -- the ready-made collection it was created from (2.11, Builder\Presets); empty = its own
    schema_org     TEXT NULL,                           -- structured data of item pages: {"typ": "Service|Person|Product|Event|FAQPage", "pole": {property: field key}} (1.9)
    stavba         MEDIUMTEXT NULL,
    stavba_koncept MEDIUMTEXT NULL,
    zmeneno        DATETIME NULL,
    PRIMARY KEY (idk),
    UNIQUE KEY ux_kolekce_seo (seo_link)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_kolekce_polozky (
    idp      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idk      INT UNSIGNED NOT NULL,
    nazev    VARCHAR(200) NOT NULL,
    seo_link VARCHAR(160) NOT NULL,
    data     MEDIUMTEXT NOT NULL,
    seo_titulek VARCHAR(200) NOT NULL DEFAULT '',       -- custom <title>, empty = the name (1.9)
    popis    VARCHAR(300) NOT NULL DEFAULT '',          -- meta description, empty = from the first text field
    obrazek  VARCHAR(255) NOT NULL DEFAULT '',          -- image for sharing (og:image), empty = the first image field
    noindex  TINYINT(1) NOT NULL DEFAULT 0,
    canonical_url VARCHAR(500) NOT NULL DEFAULT '',     -- canonical address of the item page (3.22), empty = the item itself
    poradi   INT NOT NULL DEFAULT 100,
    zobrazit TINYINT(1) NOT NULL DEFAULT 1,
    zverejnit_od DATETIME NULL,                         -- a hidden item publishes itself at this moment
    valid_until DATE NULL,                              -- true until: the day after, the item hides itself (2.10, Core\Validity)
    review_by DATE NULL,                                -- review by: on this day the site audit asks for a check (2.10)
    jazyk    VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',
    datum    DATETIME NOT NULL,
    zmeneno  DATETIME NULL,
    links_checked DATETIME NULL,                        -- when the links in the item's fields were last checked (2.14, Core\Links)
    smazano  DATETIME NULL,                     -- in the trash since (deleted permanently after 30 days); NULL = not in the trash
    owner_id INT UNSIGNED NULL,                         -- responsible person (ka_uzivatele.idu), responsibility only; NULL = nobody (3.24, migration 0110)
    hledani  MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL, -- normalized search text (3.53, Core\SearchIndex); NULL = to index (migration 0141)
    PRIMARY KEY (idp),
    UNIQUE KEY ux_kolekce_polozky_seo (idk, jazyk, seo_link),
    KEY ix_kolekce_polozky (idk, zobrazit, poradi),
    KEY ix_kolekce_polozky_zverejnit (zverejnit_od),
    KEY ix_kolekce_polozky_owner (owner_id),
    CONSTRAINT fk_kolekce_polozky FOREIGN KEY (idk) REFERENCES ka_kolekce (idk) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- The collection's item template in other site languages (the default language is in ka_kolekce); without a row the default language's template applies.
CREATE TABLE ka_kolekce_sablony (
    idk            INT UNSIGNED NOT NULL,
    jazyk          VARCHAR(35) CHARACTER SET ascii NOT NULL,
    stavba         MEDIUMTEXT NULL,
    stavba_koncept MEDIUMTEXT NULL,
    zmeneno        DATETIME NULL,
    PRIMARY KEY (idk, jazyk),
    CONSTRAINT fk_kolekce_sablony FOREIGN KEY (idk) REFERENCES ka_kolekce (idk) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Categories of a collection (3.7, Builder\CollectionCategories): two levels – a category and its subcategories – each with a
-- landing page /<collection>/<category> and /<collection>/<category>/<subcategory> drawn by the collection's category
-- template. The tree, the order, the image and the visibility are shared by every language; the name, the address and the
-- texts are per language (ka_collection_category_texts) – a category is in a language version when it has a text row there.
-- A category address never equals an item address of the same collection (refused on save, both ways).
CREATE TABLE ka_collection_categories (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idk        INT UNSIGNED NOT NULL,                   -- the collection (ka_kolekce)
    parent_id  INT UNSIGNED NULL,                       -- the top-level category of a subcategory; NULL = a top-level category
    image      VARCHAR(255) NOT NULL DEFAULT '',        -- a path in Media or an https address
    sort_order INT NOT NULL DEFAULT 100,
    visible    TINYINT(1) NOT NULL DEFAULT 1,           -- a hidden category has no page and is in no list (a draft from a drafts-only connection)
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY ix_collection_categories (idk, parent_id, sort_order),
    KEY ix_collection_categories_parent (parent_id),
    CONSTRAINT fk_collection_categories_collection FOREIGN KEY (idk) REFERENCES ka_kolekce (idk) ON DELETE CASCADE,
    CONSTRAINT fk_collection_categories_parent FOREIGN KEY (parent_id) REFERENCES ka_collection_categories (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_collection_category_texts (
    category_id     INT UNSIGNED NOT NULL,
    language        VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',        -- '' = the default language
    idk             INT UNSIGNED NOT NULL,              -- the collection once more: the address is unique within it and the language
    name            VARCHAR(200) NOT NULL,
    slug            VARCHAR(160) NOT NULL,
    description     MEDIUMTEXT NOT NULL,                -- formatted text (HTML through the allow-list, WpContent::safeHtml)
    seo_title       VARCHAR(200) NOT NULL DEFAULT '',   -- custom <title>, empty = the name
    seo_description VARCHAR(300) NOT NULL DEFAULT '',   -- meta description, empty = the beginning of the description
    PRIMARY KEY (category_id, language),
    UNIQUE KEY ux_collection_category_slug (idk, language, slug),
    CONSTRAINT fk_collection_category_texts FOREIGN KEY (category_id) REFERENCES ka_collection_categories (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Which categories an item belongs to (one or more; an item row is one language version, so is its assignment).
CREATE TABLE ka_collection_item_categories (
    idp         INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (idp, category_id),
    KEY ix_collection_item_categories (category_id),
    CONSTRAINT fk_collection_item_categories_item FOREIGN KEY (idp) REFERENCES ka_kolekce_polozky (idp) ON DELETE CASCADE,
    CONSTRAINT fk_collection_item_categories_category FOREIGN KEY (category_id) REFERENCES ka_collection_categories (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- The category template of a collection from the builder (3.7), per language ('' = the default language; a language
-- without its own row uses the default one, and without any row the built-in default template draws the page).
CREATE TABLE ka_collection_category_templates (
    idk            INT UNSIGNED NOT NULL,
    jazyk          VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',
    stavba         MEDIUMTEXT NULL,
    stavba_koncept MEDIUMTEXT NULL,
    zmeneno        DATETIME NULL,
    PRIMARY KEY (idk, jazyk),
    CONSTRAINT fk_collection_category_templates FOREIGN KEY (idk) REFERENCES ka_kolekce (idk) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Document library (2.11, Core\Documents): the previous files of a document, kept for good when its file changes.
CREATE TABLE ka_document_versions (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idp         INT UNSIGNED NOT NULL,                  -- the document (ka_kolekce_polozky)
    file        VARCHAR(500) NOT NULL,                  -- the replaced file: a path in Media or an https address
    version     VARCHAR(100) NOT NULL DEFAULT '',       -- the version number the document stated at the time
    replaced_at DATETIME     NOT NULL,
    replaced_by VARCHAR(100) NOT NULL DEFAULT '',       -- who replaced it (user name, "(Claude)" over MCP)
    PRIMARY KEY (id),
    KEY ix_document_versions_item (idp, id),
    CONSTRAINT fk_document_versions_item FOREIGN KEY (idp) REFERENCES ka_kolekce_polozky (idp) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Downloads of a document's stable address (/<collection>/<document>/latest) per day – counts only, no personal data.
CREATE TABLE ka_document_downloads (
    idp   INT UNSIGNED NOT NULL,
    day   DATE         NOT NULL,
    count INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (idp, day),
    CONSTRAINT fk_document_downloads_item FOREIGN KEY (idp) REFERENCES ka_kolekce_polozky (idp) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Site menus ("Vzhled → Menu", Appearance → Menu): main and footer, for each language version. Without a row the main menu is composed of pages „v menu“ (in menu).
CREATE TABLE ka_menu (
    umisteni VARCHAR(20) NOT NULL,                    -- hlavni | paticka
    jazyk    VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',             -- '' = the site's default language
    polozky  MEDIUMTEXT NOT NULL,                     -- JSON [{typ: stranka|odkaz|novinky|skupina, ids, url, text, nove_okno, deti: […]}]
    zmeneno  DATETIME NULL,
    PRIMARY KEY (umisteni, jazyk)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_stranky_revize (
    idr     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ids     INT UNSIGNED NOT NULL,
    datum   DATETIME NOT NULL,
    kdo     INT UNSIGNED NULL,
    titulek VARCHAR(200) NOT NULL,
    text    MEDIUMTEXT NOT NULL,
    PRIMARY KEY (idr),
    KEY ix_stranky_revize (ids, idr),
    CONSTRAINT fk_stranky_revize_stranka FOREIGN KEY (ids) REFERENCES ka_stranky (ids) ON DELETE CASCADE,
    CONSTRAINT fk_stranky_revize_kdo FOREIGN KEY (kdo) REFERENCES ka_uzivatele (idu) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Sections the site saved from the builder into its own library (panel "Přidat → Moje sekce", Add → My sections).
CREATE TABLE ka_sekce (
    idx     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nazev   VARCHAR(100) NOT NULL,
    prvek   MEDIUMTEXT NOT NULL,                      -- JSON of one element (usually a section) including its contents
    kit_key VARCHAR(80) NULL,                         -- the key it came with from a fleet design kit (2.16, Fleet\Kit): the next kit updates it
    zmeneno DATETIME NULL,
    PRIMARY KEY (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Components: reusable builder blocks. vlastnosti = JSON [{klic, popisek, typ, vychozi}] – in the component as {{klic}},
-- every use (element „komponenta“) gives them its own values. A change to the component shows everywhere it is used.
-- Popups as site parts: their own build in the builder, trigger, display rules (JSON), frequency and counters without cookies.
CREATE TABLE ka_popupy (
    idpp           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nazev          VARCHAR(100) NOT NULL,
    adresa         VARCHAR(60)  NOT NULL,
    typ            VARCHAR(20)  NOT NULL DEFAULT 'okno',
    spoustec       VARCHAR(20)  NOT NULL DEFAULT 'cas',
    hodnota        SMALLINT UNSIGNED NOT NULL DEFAULT 5,
    pravidla       TEXT NOT NULL,
    cetnost        VARCHAR(20)  NOT NULL DEFAULT 'relace',
    dni            SMALLINT UNSIGNED NOT NULL DEFAULT 7,
    aktivni        TINYINT(1) NOT NULL DEFAULT 0,
    valid_until    DATE NULL,                             -- true until: the day after, the pop-up switches itself off (2.10, Core\Validity)
    review_by      DATE NULL,                             -- review by: on this day the site audit asks for a check (2.10)
    poradi         SMALLINT NOT NULL DEFAULT 100,
    stavba         MEDIUMTEXT NULL,
    stavba_koncept MEDIUMTEXT NULL,
    zobrazeni      INT UNSIGNED NOT NULL DEFAULT 0,
    zavreni        INT UNSIGNED NOT NULL DEFAULT 0,
    konverze       INT UNSIGNED NOT NULL DEFAULT 0,
    zmeneno        DATETIME NULL,
    PRIMARY KEY (idpp),
    UNIQUE KEY ux_popupy_adresa (adresa)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_komponenty (
    idm            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nazev          VARCHAR(100) NOT NULL,
    vlastnosti     TEXT NOT NULL,
    stavba         MEDIUMTEXT NULL,
    stavba_koncept MEDIUMTEXT NULL,
    kit_key        VARCHAR(80) NULL,                  -- the key it came with from a fleet design kit (2.16, Fleet\Kit): the next kit updates its draft
    zmeneno        DATETIME NULL,
    PRIMARY KEY (idm)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Newsletter extension: subscribers signed up via the "Odběr novinek" (News subscription) element (double opt-in).
CREATE TABLE ka_odberatele (
    ido       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email     VARCHAR(190) NOT NULL,
    stav      TINYINT UNSIGNED NOT NULL DEFAULT 0,       -- 0 awaiting confirmation, 1 confirmed
    token     CHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin     NOT NULL,                     -- confirming and unsubscribing via a link
    zdroj     VARCHAR(255) NOT NULL DEFAULT '',          -- the page they subscribed from
    kampan    VARCHAR(255) NOT NULL DEFAULT '',          -- utm_* of the page or of the visit (2.3)
    vstup     VARCHAR(255) NOT NULL DEFAULT '',          -- the first page of the visit (2.3; only with consent to marketing)
    datum     DATETIME     NOT NULL,
    potvrzeno DATETIME     NULL,
    sync       VARCHAR(10)  NOT NULL DEFAULT '',          -- mailing service: '' nothing, ceka, ok, chyba
    sync_chyba VARCHAR(255) NOT NULL DEFAULT '',
    contact_id INT UNSIGNED NULL DEFAULT NULL,           -- the customer (3.28, Core\Contacts; linked once the subscription is confirmed)
    language   VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',   -- the language version they signed up in ('' = default; 3.51)
    consent_text    VARCHAR(500) NOT NULL DEFAULT '',   -- 3.54: the consent wording shown at sign-up ('' = before 3.54 or not readable)
    consent_source  VARCHAR(64)  NOT NULL DEFAULT '',   -- 3.54: where it was given (the form source: page, item or site part)
    consent_element VARCHAR(16)  NOT NULL DEFAULT '',   -- 3.54: the id of the element that showed it
    PRIMARY KEY (ido),
    UNIQUE KEY uq_odberatel_email (email),
    UNIQUE KEY uq_odberatel_token (token),
    KEY ix_odberatele_contact (contact_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Queue of adding and removing subscribers in the mailing service (Core\Newsletter), sent by the background cleanup.
CREATE TABLE ka_odber_fronta (
    idf       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email     VARCHAR(190) NOT NULL,
    akce      VARCHAR(10)  NOT NULL,                      -- pridat | odebrat
    pokusy    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    dalsi     DATETIME NULL,                             -- next attempt; NULL = given up (visible in Subscribers)
    chyba     VARCHAR(255) NOT NULL DEFAULT '',
    vytvoreno DATETIME NOT NULL,
    PRIMARY KEY (idf),
    KEY ix_odber_fronta_dalsi (dalsi)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- OAuth 2.1 for the Claude connector (MCP): registered clients and one-time authorization codes (tokens are in ka_api_tokeny).
CREATE TABLE ka_oauth_klienti (
    idk          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id    CHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin     NOT NULL,
    tajemstvi    CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin     NOT NULL DEFAULT '',   -- sha256 client_secret; empty = public client (PKCE only)
    nazev        VARCHAR(100) NOT NULL DEFAULT '',
    presmerovani TEXT         NOT NULL,              -- JSON list of allowed redirect_uri
    vytvoren     DATETIME     NOT NULL,
    approved     DATETIME     NULL,                  -- first allowed on the consent screen (3.3.4); NULL = new, never approved
    PRIMARY KEY (idk),
    UNIQUE KEY uq_oauth_klient (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_oauth_kody (
    otisk        CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin     NOT NULL,              -- sha256 of the code
    client_id    CHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin     NOT NULL,
    idu          INT UNSIGNED NOT NULL,
    presmerovani VARCHAR(500) NOT NULL,
    vyzva        VARCHAR(128) NOT NULL,              -- code_challenge (PKCE, S256)
    access       VARCHAR(10)  NOT NULL DEFAULT 'full', -- the access chosen on the consent screen
    tool_set     VARCHAR(16)  NOT NULL DEFAULT 'all',  -- the tool set chosen on the consent screen (3.10)
    expirace     DATETIME     NOT NULL,
    PRIMARY KEY (otisk)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Refresh tokens exchanged for a new pair (3.3.4, Front\OAuth::refresh): within REFRESH_GRACE seconds the old token
-- returns the same pair again, later it revokes the client's tokens for the user (reuse = theft).
CREATE TABLE ka_oauth_rotated (
    hash       CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin     NOT NULL,              -- sha256 of the rotated refresh token
    client_id  CHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin     NOT NULL,
    idu        INT UNSIGNED NOT NULL,
    salt       CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin     NOT NULL,              -- with the old token it derives the pair it was rotated into
    rotated_at DATETIME     NOT NULL,
    expires_at DATETIME     NOT NULL,              -- the record goes then: OAuth::ROTATED_LIFETIME after the rotation (3.10.1), at most the old token's expiry
    PRIMARY KEY (hash),
    KEY ix_oauth_rotated_client (client_id, idu),
    KEY ix_oauth_rotated_at (rotated_at)                       -- the newest refresh (3.18, Core\ClaudeConnection)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Newsletters (1.5): one e-mail template styled by the design system (Core\Mailing). The rendered e-mail is kept from
-- the start of sending, so every subscriber gets the same content. The queue holds recipients only while sending;
-- a day after a newsletter finishes its rows are deleted and only the counts and dates remain.
CREATE TABLE ka_newsletters (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    subject      VARCHAR(200) NOT NULL,
    preheader    VARCHAR(200) NOT NULL DEFAULT '',          -- preview text shown next to the subject in the inbox
    intro        TEXT         NOT NULL,
    news_mode    VARCHAR(10)  NOT NULL DEFAULT 'latest',    -- latest | chosen | none
    news_count   TINYINT UNSIGNED NOT NULL DEFAULT 3,        -- how many of the latest news items
    news_ids     VARCHAR(500) NOT NULL DEFAULT '',          -- chosen news items (idc, comma separated)
    button_label VARCHAR(80)  NOT NULL DEFAULT '',
    button_url   VARCHAR(500) NOT NULL DEFAULT '',
    language     VARCHAR(35) CHARACTER SET ascii      NOT NULL DEFAULT '',          -- language of the fixed texts and the news items (empty = the site language)
    status       VARCHAR(10)  NOT NULL DEFAULT 'draft',     -- draft | scheduled | sending | paused | sent | cancelled
    scheduled_at DATETIME     NULL,
    html         MEDIUMTEXT   NULL,                         -- the rendered e-mail, kept from the start of sending
    text         MEDIUMTEXT   NULL,
    recipients   INT UNSIGNED NOT NULL DEFAULT 0,
    sent_count   INT UNSIGNED NOT NULL DEFAULT 0,
    failed_count INT UNSIGNED NOT NULL DEFAULT 0,
    author       INT UNSIGNED NULL,
    created      DATETIME     NOT NULL,
    changed      DATETIME     NULL,
    started_at   DATETIME     NULL,
    finished_at  DATETIME     NULL,
    paused_at    DATETIME     NULL,                         -- 3.51: paused by a person or by the brake
    pause_reason VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT '',   -- manual | brake
    resumed_at   DATETIME     NULL,
    skipped_count INT UNSIGNED NOT NULL DEFAULT 0,          -- the remainder when it ends: recipients = sent + failed + skipped
    audience     VARCHAR(20) CHARACTER SET ascii NOT NULL DEFAULT 'all',   -- 3.54: all | language (the confirmed subscribers of its language)
    audience_filter VARCHAR(20) CHARACTER SET ascii NOT NULL DEFAULT '',   -- 3.54: '' | customers
    unsubscribed_count INT UNSIGNED NOT NULL DEFAULT 0,     -- 3.54: unsubscribed through its links
    PRIMARY KEY (id),
    KEY ix_newsletters_status (status, scheduled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_newsletter_queue (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    newsletter_id INT UNSIGNED NOT NULL,
    subscriber_id INT UNSIGNED NOT NULL,
    attempts      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt  DATETIME     NULL,                        -- NULL = done (sent or given up)
    sent_at       DATETIME     NULL,
    error         VARCHAR(255) NOT NULL DEFAULT '',
    tried_at      DATETIME     NULL,                        -- the last SMTP attempt (3.51, the brake)
    reply         VARCHAR(32) CHARACTER SET ascii NOT NULL DEFAULT '',   -- its answer "<stage>:<code>:<enhanced>" (Core\Mail::lastResult)
    PRIMARY KEY (id),
    UNIQUE KEY ux_newsletter_queue (newsletter_id, subscriber_id),
    KEY ix_newsletter_queue_next (next_attempt),
    KEY ix_newsletter_queue_sent (sent_at),
    KEY ix_newsletter_queue_tried (newsletter_id, tried_at)   -- the last attempts of a send (3.51)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Look versions (1.7, Core\Look): the published look (design system, shared classes, menus) kept before a draft look
-- was published – the last 20, each can come back into the draft.
CREATE TABLE ka_look_versions (
    id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    data    MEDIUMTEXT   NOT NULL,                  -- {design_system, classes: {name: {styl, css}}, menus: {"location|language": items}}
    summary VARCHAR(500) NOT NULL DEFAULT '',       -- what the publishing changed, in words
    author  INT UNSIGNED NULL,
    created DATETIME     NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Webhook deliveries (1.8): log and retry queue of webhook calls (Core\Webhook).
CREATE TABLE ka_webhook_deliveries (
    id           INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    event        VARCHAR(40)       NOT NULL,
    url          VARCHAR(500)      NOT NULL,
    body         MEDIUMTEXT        NULL,             -- JSON sent; NULL after a successful delivery
    attempts     TINYINT UNSIGNED  NOT NULL DEFAULT 0,
    status       SMALLINT UNSIGNED NOT NULL DEFAULT 0, -- HTTP status of the last attempt (0 = no response)
    error        VARCHAR(255)      NOT NULL DEFAULT '',
    created      DATETIME          NOT NULL,
    next_attempt DATETIME          NULL,             -- NULL = nothing more to do (delivered or given up)
    delivered    DATETIME          NULL,
    PRIMARY KEY (id),
    KEY next_attempt (next_attempt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- What happened on the site (2.8, Core\Events): one table of events that feeds alert e-mails, reports and Claude
-- (list_events). Never personal data – an enquiry event names the form and the page, not the sender.
CREATE TABLE ka_events (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_at DATETIME     NOT NULL,
    type       VARCHAR(40)  NOT NULL,                       -- e.g. backup.failed, enquiry.received, update.applied
    severity   VARCHAR(10)  NOT NULL DEFAULT 'info',          -- info | warning | error
    message    VARCHAR(255) NOT NULL DEFAULT '',
    data       TEXT         NULL,                           -- JSON with ids and counts, never personal data
    PRIMARY KEY (id),
    KEY ix_events_created (created_at),
    KEY ix_events_type (type, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Background jobs (2.8, Core\Scheduler): when each job last ran, whether it worked, and how many times in a row it failed.
CREATE TABLE ka_jobs (
    name        VARCHAR(40)  NOT NULL,
    last_run    DATETIME     NULL,
    last_ok     DATETIME     NULL,
    last_error  VARCHAR(255) NOT NULL DEFAULT '',
    failures    INT UNSIGNED NOT NULL DEFAULT 0,
    runs        INT UNSIGNED NOT NULL DEFAULT 0,
    duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Firewall (2.8, Core\Firewall): addresses blocked for a while after probing for other systems or a manual block, and
-- the requests the firewall refused (kept 30 days – a security log).
CREATE TABLE ka_firewall_blocks (
    ip         VARCHAR(45)  NOT NULL,
    until      DATETIME     NOT NULL,
    reason     VARCHAR(40)  NOT NULL DEFAULT '',
    created_at DATETIME     NOT NULL,
    PRIMARY KEY (ip),
    KEY ix_firewall_blocks_until (until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_firewall_log (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_at DATETIME     NOT NULL,
    ip         VARCHAR(45)  NOT NULL,
    reason     VARCHAR(40)  NOT NULL,                      -- list | country | rate | probe | temporary
    path       VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY ix_firewall_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Fleet console (2.9, Kaleta\Fleet): a Kaleta install with the extension "fleet" keeps the sites paired with it – each
-- site's public key (it signs its heartbeat), the latest heartbeat, the uptime the console checks itself, the update ring,
-- and the customer it belongs to. One-time pairing codes are stored as hashes. The relay_* columns are never written or
-- read; they stay until 4.1 (its first migration drops them), because 3.61 code restored by a failed 4.0 update still reads them.
CREATE TABLE ka_fleet_sites (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(150) NOT NULL DEFAULT '',
    url             VARCHAR(255) NOT NULL,
    public_key      VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin  NOT NULL,                  -- base64 Ed25519 key of the site
    relay_token     VARCHAR(80)  NULL,                      -- the site's Claude token for the console; never shown or exported
    relay_access    VARCHAR(10)  NOT NULL DEFAULT '',       -- '' (no relay) | read | drafts | full
    relay_expires   DATETIME     NULL,
    ring            VARCHAR(10)  NOT NULL DEFAULT 'normal', -- pilot | normal | careful (3.30, Fleet\Rollout; canary before)
    manage_updates  TINYINT(1)   NOT NULL DEFAULT 0,        -- the site lets the console decide when updates install
    update_allowed  VARCHAR(30)  NOT NULL DEFAULT '',       -- the version the console allowed the site to install
    paired_at       DATETIME     NOT NULL,
    last_seen       DATETIME     NULL,                      -- the last heartbeat
    last_ts         INT UNSIGNED NOT NULL DEFAULT 0,        -- its time stamp: an older or repeated heartbeat is refused
    heartbeat       MEDIUMTEXT   NULL,                      -- the last heartbeat (JSON)
    version         VARCHAR(30)  NOT NULL DEFAULT '',
    version_since   DATETIME     NULL,
    status          VARCHAR(10)  NOT NULL DEFAULT '',       -- the site's own health summary: ok | warning | error
    up              TINYINT(1)   NULL,                      -- the console's own check: 1 up, 0 down, NULL not checked yet
    up_status       SMALLINT     NOT NULL DEFAULT 0,        -- the HTTP status of the last check (0 = no answer)
    up_checked      DATETIME     NULL,
    up_changed      DATETIME     NULL,
    up_failures     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    silent_reported TINYINT(1)   NOT NULL DEFAULT 0,        -- "stopped reporting" already recorded as an event
    customer_id     INT UNSIGNED NULL,                      -- 3.17: ka_fleet_customers (Fleet\Customers), NULL = none
    note            VARCHAR(1000) NOT NULL DEFAULT '',      -- 3.17: the owner's own note; it stays on the console
    update_window   VARCHAR(40)  NULL,                      -- 3.30: the site's own maintenance window (Fleet\Rollout), NULL = its customer's, '' = any time
    PRIMARY KEY (id),
    UNIQUE KEY uq_fleet_sites_key (public_key),
    KEY ix_fleet_sites_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Customers of a fleet console (3.17, Fleet\Customers): a name per group of sites, renamed in one place.
CREATE TABLE ka_fleet_customers (
    id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    update_window VARCHAR(40) NOT NULL DEFAULT '',          -- 3.30: when its sites may install a new version ("1234567|HH:MM-HH:MM", Fleet\Rollout), '' = any time
    PRIMARY KEY (id),
    UNIQUE KEY uq_fleet_customers_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Reminders of the expiry calendar sent (3.30, Fleet\Calendar): one row per site, kind (certificate | domain), date and
-- "days before" – each reminder goes out once; a renewed certificate has a new date and so new reminders. Kept 400 days.
CREATE TABLE ka_fleet_expiry_reminders (
    site_id     INT UNSIGNED NOT NULL,
    kind        VARCHAR(20) NOT NULL,
    expires     DATE NOT NULL,
    days_before SMALLINT UNSIGNED NOT NULL,
    sent_at     DATETIME NOT NULL,
    PRIMARY KEY (site_id, kind, expires, days_before),
    KEY ix_fleet_expiry_reminders_sent (sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- States accepted on the console (3.39, Fleet\Acceptances): the operator accepts one check of one site in its current state
-- (warn | bad) with a note until a day – it leaves Today's open groups, alerts and the digest's attention until that day or
-- until the check's state changes (a worse one re-opens it). Stored on the console only; nothing is sent to the site.
CREATE TABLE ka_fleet_acceptances (
    site_id     INT UNSIGNED NOT NULL,
    check_id    VARCHAR(40) NOT NULL,                       -- a key of Fleet\Checks::CHECKS
    state       VARCHAR(10) NOT NULL,                       -- warn | bad: the state accepted
    reason      VARCHAR(64) NOT NULL DEFAULT '',            -- the check's specific problem (Fleet\Checks 'reason', 3.39 review M3)
    note        VARCHAR(200) NOT NULL DEFAULT '',
    ends_on     DATE NOT NULL,                              -- the last day it holds
    accepted_by INT UNSIGNED NULL,                          -- ka_uzivatele.idu
    accepted_at DATETIME NOT NULL,
    PRIMARY KEY (site_id, check_id),
    KEY ix_fleet_acceptances_ends (ends_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_fleet_pairing (
    code_hash  CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin     NOT NULL,                       -- sha256 of the one-time code
    created_at DATETIME     NOT NULL,
    expires_at DATETIME     NOT NULL,
    used_at    DATETIME     NULL,
    site_id    INT UNSIGNED NULL,
    PRIMARY KEY (code_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Shared design kit of a fleet (2.16, Fleet\Kit): the console snapshots its design system, chosen classes, components and
-- saved sections into numbered versions. Member sites that opted in fetch the newest one (announced in the heartbeat reply,
-- handed over signed by the console) and apply it as drafts only. manifest = JSON {design_system, classes, components, sections}.
CREATE TABLE ka_fleet_kits (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    version    INT UNSIGNED NOT NULL,
    created_at DATETIME     NOT NULL,
    created_by INT UNSIGNED NULL,
    manifest   MEDIUMTEXT   NOT NULL,
    sha256     CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin     NOT NULL,                       -- of the manifest bytes: a site checks the kit it fetched against the announced hash
    summary    VARCHAR(255) NOT NULL DEFAULT '',            -- what it carries, in words
    customer_id INT UNSIGNED NULL,                          -- 3.17: only for this customer's sites (Fleet\Customers), NULL = every site
    PRIMARY KEY (id),
    UNIQUE KEY uq_fleet_kits_version (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Fleet history (3.17, Fleet\History): one row per site and day – the uptime checks added up as they run (answered or
-- not, response time), and the day's last status, version, attention and what waited from the stored heartbeat (the
-- hourly job). Kept 400 days. Counts only, never personal data.
CREATE TABLE ka_fleet_history (
    site_id           INT UNSIGNED NOT NULL,
    day               DATE NOT NULL,
    checks_ok         INT UNSIGNED NOT NULL DEFAULT 0,     -- uptime checks answered (below HTTP 500)
    checks_failed     INT UNSIGNED NOT NULL DEFAULT 0,
    response_ms_total INT UNSIGNED NOT NULL DEFAULT 0,     -- the response times of the answered checks added up
    response_count    INT UNSIGNED NOT NULL DEFAULT 0,
    status            VARCHAR(10) NOT NULL DEFAULT '',     -- the site's own health summary: ok | warning | error
    version           VARCHAR(30) NOT NULL DEFAULT '',
    attention         SMALLINT UNSIGNED NULL,              -- Console::attention score; NULL = not recorded that day
    reasons           VARCHAR(255) NOT NULL DEFAULT '',    -- its reasons, comma separated (Console::REASONS)
    enquiries_new     INT UNSIGNED NULL,
    requests_open     INT UNSIGNED NULL,
    waiting_total     INT UNSIGNED NULL,                   -- "Waiting for you" on the site, all kinds together
    audit_total       INT UNSIGNED NULL,
    failed_sign_ins   INT UNSIGNED NULL,                   -- in the 7 days before
    problems          INT UNSIGNED NULL,                   -- health problems the site reports
    report_summary    VARCHAR(500) NULL,                   -- the site's monthly report headline counts (JSON, heartbeat report_summary)
    updated_at        DATETIME NULL,
    PRIMARY KEY (site_id, day),
    KEY ix_fleet_history_day (day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- The periods a site did not answer the console (3.17, Fleet\History): opened when the console marks it down (two failed
-- checks in a row), closed when it answers again. Kept 400 days.
CREATE TABLE ka_fleet_incidents (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id    INT UNSIGNED NOT NULL,
    started_at DATETIME NOT NULL,                          -- the first failed check
    ended_at   DATETIME NULL,                              -- NULL = still down
    status     SMALLINT NOT NULL DEFAULT 0,                -- the HTTP status when it went down (0 = no answer)
    PRIMARY KEY (id),
    KEY ix_fleet_incidents_site (site_id, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- The monthly fleet report per customer (3.17, Fleet\Report): built on the 1st from the console's own history for the
-- previous month, one row per customer (0 = the sites without one), kept 24 months, printable on A4 like the site's
-- monthly report. A summary of what happened – never an invoice, never personal data.
CREATE TABLE ka_fleet_reports (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    month          CHAR(7) CHARACTER SET ascii NOT NULL,   -- YYYY-MM
    customer_id    INT UNSIGNED NOT NULL DEFAULT 0,        -- ka_fleet_customers.id (Fleet\Customers), 0 = the sites without a customer; a renamed customer keeps its reports
    customer       VARCHAR(150) NOT NULL DEFAULT '',       -- the customer's name when the report was made
    created_at     DATETIME NOT NULL,
    rebuilt_at     DATETIME NULL,                          -- an administrator rebuilt it from the history still kept
    schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,   -- Report::SCHEMA of the JSON
    data           MEDIUMTEXT NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY ux_fleet_reports_month_customer (month, customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Business facts (2.10, Core\Facts): typed facts the site states in many places – {{fact.key}} in pages, site parts and
-- news, schema.org, llms.txt and MCP. A language version may have its own value of a text fact. Every change of a value
-- is kept, so the old value can be found in sentences that still say it.
CREATE TABLE ka_facts (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    fact_key    VARCHAR(40)  NOT NULL,                      -- a-z, digits, _; used as {{fact.<key>}}
    language    VARCHAR(35) CHARACTER SET ascii   NOT NULL DEFAULT '',           -- '' = the default language
    label       VARCHAR(150) NOT NULL DEFAULT '',
    type        VARCHAR(10)  NOT NULL DEFAULT 'text',       -- text | number | money | date | year | phone | email | url
    value       VARCHAR(500) NOT NULL DEFAULT '',
    schema_prop VARCHAR(40)  NOT NULL DEFAULT '',           -- a schema.org property of the organisation, e.g. foundingDate
    source      VARCHAR(255) NOT NULL DEFAULT '',           -- where the fact comes from (a note or a link)
    updated_at  DATETIME     NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_facts_key (fact_key, language)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_fact_history (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    fact_key   VARCHAR(40)  NOT NULL,
    language   VARCHAR(35) CHARACTER SET ascii   NOT NULL DEFAULT '',
    old_value  VARCHAR(500) NOT NULL DEFAULT '',
    new_value  VARCHAR(500) NOT NULL DEFAULT '',
    changed_at DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY ix_fact_history_key (fact_key, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Exceptions to the opening hours (2.10, Core\Hours): holidays, a closed day, shorter hours. They change "open now",
-- the hours of the day and the structured data, and show a notice bar on the site a few days ahead until they end.
CREATE TABLE ka_hours_exceptions (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    date_from   DATE         NOT NULL,
    date_to     DATE         NOT NULL,
    closed      TINYINT(1)   NOT NULL DEFAULT 1,
    hours       VARCHAR(100) NOT NULL DEFAULT '',           -- when open: 9:00-12:00, more ranges with a comma
    note        VARCHAR(150) NOT NULL DEFAULT '',           -- e.g. Christmas, inventory
    notice_days TINYINT UNSIGNED NOT NULL DEFAULT 7,        -- the notice bar this many days ahead (0 = no bar)
    proposed    TINYINT(1)   NOT NULL DEFAULT 0,            -- 1 = proposed by a drafts-only Claude connection; ignored until a person applies it (3.2)
    created_at  DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY ix_hours_exceptions_to (date_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Industry blueprints applied on the site (2.11, Core\Blueprint): manifest = the JSON with presets, facts, questions,
-- audit checks and instructions for Claude.
CREATE TABLE ka_blueprints (
    bkey       VARCHAR(40) NOT NULL,
    nazev      VARCHAR(100) NOT NULL DEFAULT '',
    manifest   MEDIUMTEXT NOT NULL,
    applied_at DATETIME NOT NULL,
    PRIMARY KEY (bkey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Official notice board (2.11, Core\Notices): the append-only audit trail of notices – who created or changed a notice and
-- what changed (field keys with the old and new value), and the day the board posted and took down each one. Rows are
-- never edited or deleted, and a notice is never deleted either, so the table stands on its own (no foreign key).
CREATE TABLE ka_notice_log (
    id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idp     INT UNSIGNED NOT NULL,                       -- the notice (ka_kolekce_polozky.idp)
    action  VARCHAR(12)  NOT NULL,                       -- created | changed | posted | taken_down
    `at`    DATETIME     NOT NULL,
    `by`    VARCHAR(100) NOT NULL DEFAULT '',            -- user name, "Claude" or "system"
    fields  MEDIUMTEXT   NOT NULL,                       -- JSON: key => [old, new], the job writes {action: date}
    PRIMARY KEY (id),
    KEY ix_notice_log_item (idp, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Testimonial requests (2.12, Core\Testimonials): a personal link after an enquiry; the answer becomes a hidden draft
-- reference with the consent the customer gave. Only a hash of the token is stored.
CREATE TABLE ka_testimonial_requests (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idp         INT UNSIGNED NULL,
    token_hash  CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    email       VARCHAR(190) NOT NULL DEFAULT '',
    created_at  DATETIME NOT NULL,
    expires_at  DATETIME NOT NULL,
    used_at     DATETIME NULL,
    item_id     INT UNSIGNED NULL,
    consent     TEXT NULL,
    sent_at     DATETIME NULL,                               -- e-mailed (3.51: once per enquiry); NULL = only the link was given
    refuse_hash CHAR(64) CHARACTER SET ascii NULL,           -- SHA-256 of the refuse code its e-mail carried (3.51; NULL = none, never a request from before)
    mail_id     INT UNSIGNED NULL,                           -- the ka_posta row of an e-mail still in the mail queue (3.51; NULL = delivered or not queued)
    PRIMARY KEY (id),
    UNIQUE KEY ux_testimonial_token (token_hash),
    KEY ix_testimonial_enquiry (idp)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Outbound connectors (2.13, Core\Connectors): the outside services a site is connected to (Google, a CRM), their
-- credentials encrypted with the site's key, the queue of deliveries with retries, and a log of every call without its
-- content (enquiries carry personal data).
CREATE TABLE ka_connectors (
    service       VARCHAR(20) NOT NULL,
    account       VARCHAR(190) NOT NULL DEFAULT '',   -- what the connection is (an e-mail, a company name) for the admin
    client_id     VARCHAR(255) NOT NULL DEFAULT '',   -- the site's own OAuth app (Google), entered by an administrator
    secret        TEXT NULL,                          -- encrypted: the OAuth client secret or an API token
    access_token  TEXT NULL,                          -- encrypted
    refresh_token TEXT NULL,                          -- encrypted
    expires_at    DATETIME NULL,
    scopes        VARCHAR(500) NOT NULL DEFAULT '',
    config        TEXT NULL,                          -- JSON: what to sync where (a sheet, a location, a pipeline)
    connected_at  DATETIME NULL,
    connected_by  VARCHAR(100) NOT NULL DEFAULT '',
    last_error    VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (service)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_connector_queue (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    action       VARCHAR(40) NOT NULL,                -- e.g. sheets.append, crm.lead, gbp.hours
    payload      MEDIUMTEXT NULL,                     -- JSON; emptied once delivered
    attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt DATETIME NULL,                       -- NULL = done or given up
    last_error   VARCHAR(255) NOT NULL DEFAULT '',
    created_at   DATETIME NOT NULL,
    delivered_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY ix_connector_queue_next (next_attempt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_connector_log (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_at  DATETIME NOT NULL,
    service     VARCHAR(20) NOT NULL,
    action      VARCHAR(60) NOT NULL DEFAULT '',
    status      SMALLINT UNSIGNED NOT NULL DEFAULT 0, -- the HTTP status; 0 = no answer
    ok          TINYINT(1) NOT NULL DEFAULT 0,
    ms          INT UNSIGNED NOT NULL DEFAULT 0,
    error       VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY ix_connector_log_service (service, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Whistleblowing channel (2.14, Core\Whistleblowing): reports under the EU Whistleblower Directive. The text, the contact,
-- the attachment list and every message are encrypted with the site's key; only a hash of the reporter's access code is
-- stored; no IP address anywhere. Not exported with the site, not reachable over MCP.
CREATE TABLE ka_whistleblowing_cases (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    number          VARCHAR(12) NOT NULL,              -- the case number the reporter knows: "2026-0007"
    created_at      DATETIME NOT NULL,
    status          VARCHAR(12) NOT NULL DEFAULT 'received', -- received | acknowledged | in_progress | closed
    acknowledged_at DATETIME NULL,                     -- acknowledgement of receipt (due within 7 days)
    feedback_due    DATETIME NOT NULL,                 -- created_at + 3 months
    closed_at       DATETIME NULL,                     -- closed cases are deleted after the retention period
    flood           TINYINT(1) NOT NULL DEFAULT 0,     -- received when 20 or more came in the hour before (3.3.3)
    text            MEDIUMTEXT NOT NULL,               -- encrypted
    contact         TEXT NULL,                         -- encrypted: name and contact, NULL = anonymous
    attachments     TEXT NULL,                         -- encrypted JSON: [{name, path, size}], files in storage/oznameni/
    code_hash       CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,                 -- sha256 of the case number and the access code
    PRIMARY KEY (id),
    UNIQUE KEY ux_whistleblowing_number (number),
    KEY ix_whistleblowing_status (status, closed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_whistleblowing_messages (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    case_id    INT UNSIGNED NOT NULL,
    sender     VARCHAR(10) NOT NULL,                   -- reporter | handler
    text       TEXT NOT NULL,                          -- encrypted
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_whistleblowing_messages_case (case_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Search data (2.13, Core\SearchData): what Google Search Console and Bing Webmaster Tools know about the site, stored
-- once a day by the job search_data as a snapshot of the last 28 days – the top queries and pages with clicks,
-- impressions, CTR and the average position, and for Google the sitemaps (kind sitemap: key = the sitemap address,
-- impressions = pages submitted, clicks = pages indexed). Kept 16 months.
CREATE TABLE ka_search_stats (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    day         DATE NOT NULL,                          -- the day of the snapshot (it covers the 28 days before it)
    engine      VARCHAR(10) NOT NULL,                   -- google | bing
    kind        VARCHAR(10) NOT NULL,                   -- query | page | sitemap
    `key`       VARCHAR(255) NOT NULL,                  -- the query, the page address or the sitemap address
    clicks      INT UNSIGNED NOT NULL DEFAULT 0,
    impressions INT UNSIGNED NOT NULL DEFAULT 0,
    ctr         DECIMAL(6,2) NOT NULL DEFAULT 0,        -- per cent
    position    DECIMAL(6,1) NOT NULL DEFAULT 0,        -- the average position in the results, 1 = first
    PRIMARY KEY (id),
    KEY ix_search_stats_day (engine, kind, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Social post drafts (2.13, Core\SocialDrafts): when a news item is published, a draft per chosen network with a tracked
-- link and an image. A person edits, copies and posts it – the site never posts anywhere.
CREATE TABLE ka_social_drafts (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idc        INT UNSIGNED NOT NULL,
    network    VARCHAR(20)  NOT NULL,                      -- facebook | linkedin | x | instagram
    text       TEXT         NOT NULL,
    link       VARCHAR(500) NOT NULL DEFAULT '',           -- the news URL with utm_source, utm_medium, utm_campaign
    image      VARCHAR(500) NOT NULL DEFAULT '',           -- the news image or the picture the site draws (/og/…)
    created_at DATETIME     NOT NULL,
    copied_at  DATETIME     NULL,                          -- when the person marked it as posted
    PRIMARY KEY (id),
    UNIQUE KEY uq_social_drafts (idc, network),
    CONSTRAINT fk_social_drafts_clanek FOREIGN KEY (idc) REFERENCES ka_novinky (idc) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Customer reviews from the Google Business Profile (2.13, Core\GoogleBusiness): the latest reviews as Google shows them
-- publicly (display name, stars, text, the owner's reply), fetched once a day; a review gone from Google goes from here,
-- disconnecting Google empties the table. The profile's average rating and review count are in the settings
-- google_rating and google_reviews.
CREATE TABLE ka_google_reviews (
    review_id   VARCHAR(190) NOT NULL,              -- Google's reviewId
    author      VARCHAR(190) NOT NULL DEFAULT '',   -- the reviewer's public display name
    stars       TINYINT UNSIGNED NOT NULL DEFAULT 0,
    comment     TEXT NULL,
    reviewed_at DATETIME NOT NULL,
    reply       TEXT NULL,                          -- the owner's reply
    replied_at  DATETIME NULL,
    fetched_at  DATETIME NOT NULL,                  -- the last fetch that returned it
    PRIMARY KEY (review_id),
    KEY ix_google_reviews_time (stars, reviewed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Agent notebook (2.15, Core\Notebook): notes for whoever works on the site next – Claude in a new conversation or a
-- colleague: decisions ("we never use the word cheap"), style rules, photo credits, the history of the redesign, what
-- the client is sensitive about. Pinned notes come first; the author is the user's name or the Claude connection name.
CREATE TABLE ka_notebook (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    topic      VARCHAR(60)  NOT NULL DEFAULT 'other',      -- decisions | style | credits | history | todo | other
    title      VARCHAR(150) NOT NULL,
    text       TEXT         NOT NULL,                      -- plain text
    pinned     TINYINT(1)   NOT NULL DEFAULT 0,
    author     VARCHAR(100) NOT NULL DEFAULT '',           -- the user's name, or the name of the Claude connection
    via        VARCHAR(100) NOT NULL DEFAULT '',           -- 3.39 (N110): the Claude connection it was written through; '' = a person in the administration
    access     VARCHAR(10)  NOT NULL DEFAULT '',           -- 3.39 (N110): that connection's access (full | drafts); drafts = a proposal (never pinned)
    created_at DATETIME     NOT NULL,
    updated_at DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY ix_notebook_topic (topic, pinned, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Requests to Claude (2.15, Core\Requests): staff write what they need changed on the site in the administration
-- ("change the opening hours on Monday", "add this PDF to the price list"); Claude reads them over MCP, works as drafts
-- and answers with notes; a person publishes. Attachments are ordinary Media uploads (ka_media.ido), so Claude can use
-- them. Not in the site export: a request is work for the team, not content of the site.
CREATE TABLE ka_requests (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NOT NULL,
    author_id   INT UNSIGNED NOT NULL,                   -- ka_uzivatele.idu of the staff member who wrote it
    title       VARCHAR(190) NOT NULL,
    text        TEXT NOT NULL,
    about       VARCHAR(500) NOT NULL DEFAULT '',        -- what it is about: page:<ids> | news:<idc> | item:<idp> | a URL | ''
    attachments VARCHAR(255) NOT NULL DEFAULT '[]',      -- JSON list of ka_media.ido (up to 5 – before 3.46, and the private files Claude placed on the site)
    files       TEXT NULL,                               -- 3.46: the private attachments, a sealed JSON list [{name, ext, size, path, key, media}] (files in storage/requests/)
    status      VARCHAR(12) NOT NULL DEFAULT 'new',      -- new | in_progress | done | declined
    done_at     DATETIME NULL,                           -- when it was marked done or declined
    PRIMARY KEY (id),
    KEY ix_requests_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- The conversation of a request: Claude's notes (with links to the drafts it made) and the person's replies.
CREATE TABLE ka_request_messages (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id  INT UNSIGNED NOT NULL,
    sender      VARCHAR(10) NOT NULL,                    -- claude | person
    sender_name VARCHAR(190) NOT NULL DEFAULT '',        -- the person's name, or the name of the Claude connection
    text        TEXT NOT NULL,
    links       TEXT NULL,                               -- JSON list of {"label": …, "url": …} – the drafts Claude made
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_request_messages (request_id, id),
    CONSTRAINT fk_request_messages FOREIGN KEY (request_id) REFERENCES ka_requests (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Undo a whole Claude session (2.17, Core\AgentJournal): the changes one Claude connection makes in a row form a session;
-- every content row it changes is kept before and after, by its key, so the session can be taken back in one step.
-- Kept 30 days.
CREATE TABLE ka_agent_sessions (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    connection VARCHAR(100) NOT NULL,                   -- the name of the Claude connection
    started_at DATETIME NOT NULL,
    last_at    DATETIME NOT NULL,
    calls      INT UNSIGNED NOT NULL DEFAULT 0,          -- tool calls that change the site
    undone_at  DATETIME NULL,
    undone_by  VARCHAR(100) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY ix_agent_sessions_connection (connection, last_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_agent_journal (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    session_id INT UNSIGNED NOT NULL,
    call_no    INT UNSIGNED NOT NULL DEFAULT 0,
    tool       VARCHAR(60) NOT NULL DEFAULT '',
    tbl        VARCHAR(40) NOT NULL,
    row_key    VARCHAR(500) NOT NULL DEFAULT '',        -- JSON of the primary key; empty for an untracked write
    before_row MEDIUMTEXT NULL,                         -- JSON of the row before; NULL = the row did not exist
    after_row  MEDIUMTEXT NULL,                         -- JSON of the row after; NULL = deleted
    untracked  VARCHAR(120) NULL,                       -- a write that could not be followed row by row, and why
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_agent_journal_session (session_id, id),
    CONSTRAINT fk_agent_journal_session FOREIGN KEY (session_id) REFERENCES ka_agent_sessions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Scheduled Claude runs (2.17, Core\AgentSchedules): the site keeps the schedules (a weekly review, a monthly report, a
-- daily triage of enquiries, the open requests, or the administrator's own instructions), tells a Claude routine what is
-- due (get_due_agent_runs), records each run (report_agent_run) and notices runs nobody picked up. The site cannot run
-- Claude by itself: the run happens in Claude, over a drafts-only connection. Not in the site export: the schedule belongs
-- to the team working on the site, not to its content.
CREATE TABLE ka_agent_schedules (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(150) NOT NULL,
    task        VARCHAR(30) NOT NULL,                    -- review | report | triage | requests | custom
    text        TEXT NOT NULL,                           -- the instructions of a custom task; optional extra for the others
    cadence     VARCHAR(10) NOT NULL,                    -- daily | weekly | monthly
    day         TINYINT UNSIGNED NOT NULL DEFAULT 1,     -- weekly: ISO weekday 1–7; monthly: day of month 1–28
    time        CHAR(5) NOT NULL DEFAULT '07:00',        -- HH:MM in the site's time zone
    active      TINYINT(1) NOT NULL DEFAULT 1,
    next_due    DATETIME NULL,                           -- the next moment a run is handed out (site time)
    last_run_at DATETIME NULL,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_agent_schedules_due (active, next_due)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- One run of a schedule: handed out (running) until the routine reports it (ok | partial | failed), or missed when nobody
-- picked it up within 6 hours. The summary and the links to the drafts are what the routine reported.
CREATE TABLE ka_agent_runs (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    schedule_id INT UNSIGNED NOT NULL,
    due_at      DATETIME NOT NULL,
    started_at  DATETIME NULL,                           -- when get_due_agent_runs handed it out
    finished_at DATETIME NULL,
    status      VARCHAR(10) NOT NULL DEFAULT 'running',  -- running | ok | partial | failed | missed
    summary     TEXT NULL,
    links       TEXT NULL,                               -- JSON list of {"label": …, "url": …}
    connection  VARCHAR(100) NOT NULL DEFAULT '',        -- the name of the Claude connection that did the run
    PRIMARY KEY (id),
    KEY ix_agent_runs_schedule (schedule_id, id),
    CONSTRAINT fk_agent_runs_schedule FOREIGN KEY (schedule_id) REFERENCES ka_agent_schedules (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Online booking of appointments (3.0, Core\Booking): services, the people who provide them with their weekly hours and
-- days off, and the bookings themselves. A booking holds personal data: it follows the enquiry retention, Core\PersonalData
-- finds and erases it, and the site export carries the set-up only – never the bookings.
CREATE TABLE ka_booking_services (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name         VARCHAR(150) NOT NULL,
    duration_min SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    buffer_min   SMALLINT UNSIGNED NOT NULL DEFAULT 0,          -- time kept free after the appointment (cleaning, notes)
    price_text   VARCHAR(60) NOT NULL DEFAULT '',               -- shown to the visitor as written; no payments
    description  VARCHAR(500) NOT NULL DEFAULT '',
    active       TINYINT(1) NOT NULL DEFAULT 1,
    requires_confirmation TINYINT(1) NOT NULL DEFAULT 0,        -- 3.3: a booking is pending until the provider accepts it
    sort_order   INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_booking_staff (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name       VARCHAR(150) NOT NULL,
    email      VARCHAR(190) NOT NULL DEFAULT '',                -- gets the notifications; empty = the site e-mail
    active     TINYINT(1) NOT NULL DEFAULT 1,
    user_id    INT UNSIGNED NULL,                               -- ka_uzivatele.idu when the person has an account
    sort_order INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_booking_staff_services (
    staff_id   INT UNSIGNED NOT NULL,
    service_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (staff_id, service_id),
    KEY ix_booking_staff_services_service (service_id),
    CONSTRAINT fk_booking_staff_services_staff FOREIGN KEY (staff_id) REFERENCES ka_booking_staff (id) ON DELETE CASCADE,
    CONSTRAINT fk_booking_staff_services_service FOREIGN KEY (service_id) REFERENCES ka_booking_services (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Weekly availability of a person: several ranges a day; a person without any row works the site's opening hours.
-- service_id NULL = the general hours; a row with a service replaces the general hours for that service only.
CREATE TABLE ka_booking_hours (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id  INT UNSIGNED NOT NULL,
    service_id INT UNSIGNED NULL,
    weekday   TINYINT UNSIGNED NOT NULL,                        -- 1 = Monday … 7 = Sunday
    time_from CHAR(5) NOT NULL,                                 -- HH:MM
    time_to   CHAR(5) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_booking_hours_staff (staff_id, weekday),
    KEY ix_booking_hours_service (service_id),
    CONSTRAINT fk_booking_hours_staff FOREIGN KEY (staff_id) REFERENCES ka_booking_staff (id) ON DELETE CASCADE,
    CONSTRAINT fk_booking_hours_service FOREIGN KEY (service_id) REFERENCES ka_booking_services (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Days off and other exceptions: holidays, sick days; staff_id NULL = everyone.
CREATE TABLE ka_booking_off (
    id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id INT UNSIGNED NULL,
    off_from DATETIME NOT NULL,
    off_to   DATETIME NOT NULL,
    note     VARCHAR(150) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY ix_booking_off_to (off_to),
    KEY ix_booking_off_staff (staff_id),
    CONSTRAINT fk_booking_off_staff FOREIGN KEY (staff_id) REFERENCES ka_booking_staff (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- The bookings. service_id and staff_id have no foreign key on purpose: a past booking keeps its history after the
-- service or the person is removed (the admin refuses to remove anyone with upcoming bookings).
CREATE TABLE ka_bookings (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    service_id    INT UNSIGNED NOT NULL,
    staff_id      INT UNSIGNED NOT NULL,
    starts_at     DATETIME NOT NULL,                            -- site time zone
    ends_at       DATETIME NOT NULL,                            -- start + the service duration (the buffer is not part of it)
    name          VARCHAR(150) NOT NULL DEFAULT '',
    email         VARCHAR(190) NOT NULL DEFAULT '',
    phone         VARCHAR(40) NOT NULL DEFAULT '',
    note          VARCHAR(1000) NOT NULL DEFAULT '',
    status        VARCHAR(10) NOT NULL DEFAULT 'confirmed',     -- pending | confirmed | declined | cancelled | no_show | done
    token_hash    CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,                            -- sha256 of the customer's token (the cancel link, the .ics link)
    created_at    DATETIME NOT NULL,
    reminded_at   DATETIME NULL,
    hold_until    DATETIME NULL,                                -- pending: the time is held until then
    hold_reminded_at DATETIME NULL,                             -- pending: the provider was reminded that the hold ran out
    cancelled_at  DATETIME NULL,
    cancelled_by  VARCHAR(10) NOT NULL DEFAULT '',              -- customer | admin | claude | expired (a request closed by Kaleta, 4.0.6)
    source        VARCHAR(255) NOT NULL DEFAULT '',             -- the page the booking was made on; 'admin' when entered by hand
    language      VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',               -- the site language version the customer used ('' = default)
    anonymised_at DATETIME NULL,
    contact_id    INT UNSIGNED NULL DEFAULT NULL,               -- the customer (3.28, Core\Contacts; linked after the response, no foreign key)
    PRIMARY KEY (id),
    UNIQUE KEY ux_bookings_token (token_hash),
    KEY ix_bookings_staff_start (staff_id, starts_at),
    KEY ix_bookings_start (starts_at),
    KEY ix_bookings_email (email),
    KEY ix_bookings_contact (contact_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Other times the provider proposed for a pending booking (3.3); the customer picks one with the link in the e-mail.
CREATE TABLE ka_booking_proposals (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id INT UNSIGNED NOT NULL,
    starts_at  DATETIME NOT NULL,
    ends_at    DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_booking_proposals_booking (booking_id),
    CONSTRAINT fk_booking_proposals_booking FOREIGN KEY (booking_id) REFERENCES ka_bookings (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- A change of the time_zone setting that converts the saved moments (3.12, docs/design/4.0-data-model.md §6, Core\TimeZoneConversion):
-- one row per conversion and one per table it walks through, so a conversion stopped halfway continues where it was.
CREATE TABLE ka_time_zone_conversions (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    from_zone   VARCHAR(64)  NOT NULL,                    -- the zone the saved dates were written in
    to_zone     VARCHAR(64)  NOT NULL,                    -- the zone they are converted to (the new time_zone setting)
    started_by  INT UNSIGNED NULL,                        -- the administrator who chose to convert
    started_at  DATETIME     NOT NULL,
    finished_at DATETIME     NULL,                        -- NULL = still running (the background job "time_zone" continues it)
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE ka_time_zone_progress (
    conversion_id INT UNSIGNED NOT NULL,
    table_name    VARCHAR(64)  NOT NULL,                  -- without the prefix, as in Core\TimeZoneConversion::INSTANTS
    position      SMALLINT UNSIGNED NOT NULL DEFAULT 0,   -- smaller tables first: the busy little ones are done in the first second
    upto_key      BIGINT UNSIGNED NULL,                   -- a numeric primary key: rows above it were written after the start (already on the new clock)
    last_key      VARCHAR(1000) NOT NULL DEFAULT '',      -- JSON of the primary key of the last converted row; '' = not started
    rows_done     INT UNSIGNED NOT NULL DEFAULT 0,
    values_done   INT UNSIGNED NOT NULL DEFAULT 0,
    ambiguous     INT UNSIGNED NOT NULL DEFAULT 0,        -- values in the hour a daylight-saving change repeats: the first occurrence was taken
    out_of_range  INT UNSIGNED NOT NULL DEFAULT 0,        -- values left as they were: outside the years 1000–9999 after the move (3.12.1)
    error         VARCHAR(255) NOT NULL DEFAULT '',       -- the table could not be converted and was skipped (3.12.1); '' = fine
    finished_at   DATETIME NULL,
    PRIMARY KEY (conversion_id, table_name),
    CONSTRAINT fk_time_zone_progress_conversion FOREIGN KEY (conversion_id) REFERENCES ka_time_zone_conversions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- The archive of the monthly reports (3.16, Core\ReportArchive): the report of a past month (Core\MonthlyReport::build)
-- as JSON, kept 24 months. Built by a background job once the month has turned, independent of the e-mail; its sources
-- are kept 30–180 days only, so this is the only copy of an older month. Counts, titles and paths, never personal data.
CREATE TABLE ka_monthly_reports (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    month          CHAR(7) CHARACTER SET ascii NOT NULL,     -- YYYY-MM
    created_at     DATETIME NOT NULL,
    rebuilt_at     DATETIME NULL,                            -- an administrator rebuilt it from the data still available
    schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,     -- ReportArchive::SCHEMA of the JSON
    data           MEDIUMTEXT NOT NULL,                      -- the built report (JSON)
    PRIMARY KEY (id),
    UNIQUE KEY ux_monthly_reports_month (month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.42: departments (Core\Departments) – a name, an optional head and an optional parent department (a tree; no cycles in
-- code). enquiry_forms: names of forms (one per line) whose new enquiries go to the head (or their stand-in while away).
-- Members are ka_uzivatele.department_id. No foreign keys: removing a department clears its members and children in code.
CREATE TABLE ka_departments (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name          VARCHAR(100) NOT NULL,
    head_id       INT UNSIGNED NULL,
    parent_id     INT UNSIGNED NULL,
    enquiry_forms VARCHAR(1000) NOT NULL DEFAULT '',
    created_at    DATETIME NOT NULL,
    updated_at    DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_departments_parent (parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.42: absence periods of accounts (Core\Absences) – from and to (days of the site's clock, both included), the deputy who
-- stands in and a reason from a fixed list (Absences::REASONS – never free text, never health data). Past ones go after
-- Absences::KEEP_DAYS.
CREATE TABLE ka_absences (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    starts_on   DATE NOT NULL,
    ends_on     DATE NOT NULL,
    deputy_id   INT UNSIGNED NULL,
    reason      VARCHAR(20) NOT NULL DEFAULT 'away',
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_absences_user (user_id, ends_on),
    KEY ix_absences_ends (ends_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.49 A: saved replies of the firm (Core\SavedReplies) – offered when replying to an enquiry; no personal data, never written over MCP
CREATE TABLE ka_saved_replies (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    language   VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',   -- '' = the site's default language, else an additional language version
    category   VARCHAR(20) CHARACTER SET ascii NOT NULL DEFAULT '',   -- '' in 3.49 (the seam of a later Support tab)
    name       VARCHAR(80) NOT NULL,                                  -- what the person picks in the reply form
    subject    VARCHAR(200) NOT NULL DEFAULT '',                      -- '' = the reply's default subject
    text       TEXT NOT NULL,                                         -- with {{name}}, {{topic}}, {{company}}
    sort_order INT NOT NULL DEFAULT 0,
    updated_by INT UNSIGNED NULL,                                     -- ka_uzivatele.idu (no foreign key)
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_saved_replies_language (language, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- 3.46 (N156): the restore ledger (Core\RestoreLedger) – what a database restore must never bring back. It is never written
-- into a backup and a restore never touches it, so it outlives every restore: keyed fingerprints of erased and unsubscribed
-- e-mail addresses (HMAC with the ledger's own key, never an address), the fingerprints of sign-in tokens and passkeys a
-- restore already removed once, and the one-way ids of the site's signing keys (a backup of this site, not of another one).
CREATE TABLE ka_restore_ledger (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kind       VARCHAR(20) CHARACTER SET ascii NOT NULL,                 -- key | site | erased | unsubscribed | application_deleted (3.46.1) | token | passkey | account_lost | token_lost | passkey_lost (review L2: taken away by a restore, not revoked)
    hash       CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,  -- the fingerprint (kind key: the ledger's own random key)
    created_at DATETIME NOT NULL,                                        -- when it happened – the last time (erased and unsubscribed: reapplied to every backup older than this)
    PRIMARY KEY (id),
    UNIQUE KEY ux_restore_ledger (kind, hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Pre-orders for pickup (4.0.14, Core\Preorders, migration 0149).
CREATE TABLE ka_preorders (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pickup_day    DATE NOT NULL,                                       -- site time zone
    pickup_time   CHAR(5) CHARACTER SET ascii NOT NULL,                -- HH:MM, the start of the slot
    status        VARCHAR(12) CHARACTER SET ascii NOT NULL DEFAULT 'new',  -- new | preparing | ready | handed | no_show | cancelled
    name          VARCHAR(150) NOT NULL,
    email         VARCHAR(190) NOT NULL DEFAULT '',
    phone         VARCHAR(40) NOT NULL DEFAULT '',
    note          VARCHAR(1000) NOT NULL DEFAULT '',
    payment       VARCHAR(5) CHARACTER SET ascii NOT NULL DEFAULT 'card', -- what the customer chose: card | qr | cash
    food_total    DECIMAL(10,2) NOT NULL DEFAULT 0,                    -- the dishes at the prices of the moment of ordering
    packaging     DECIMAL(10,2) NULL,                                  -- boxes and bags, counted by the counter at pickup; NULL = not yet
    paid_total    DECIMAL(10,2) NULL,                                  -- what was paid at pickup (food + packaging)
    paid_by       VARCHAR(5) CHARACTER SET ascii NULL,                 -- how it was paid at pickup: card | qr | cash
    token_hash    CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, -- sha256 of the customer's cancel link token
    language      VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',
    source        VARCHAR(255) NOT NULL DEFAULT '',                    -- the page it was sent from
    created_at    DATETIME NOT NULL,
    updated_at    DATETIME NOT NULL,
    handed_at     DATETIME NULL,
    cancelled_at  DATETIME NULL,
    cancelled_by  VARCHAR(10) CHARACTER SET ascii NULL,                -- customer | admin
    cancel_reason VARCHAR(300) NOT NULL DEFAULT '',
    anonymised_at DATETIME NULL,                                       -- the retention removed the name, e-mail, phone and note
    PRIMARY KEY (id),
    UNIQUE KEY ux_preorders_token (token_hash),
    KEY ix_preorders_pickup (pickup_day, pickup_time, status),
    KEY ix_preorders_status (status, pickup_day),
    KEY ix_preorders_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- The dishes of a pre-order, copied at the moment of ordering: a later change of the menu never changes an order.
CREATE TABLE ka_preorder_items (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    preorder_id INT UNSIGNED NOT NULL,
    item_id     INT UNSIGNED NULL,                                     -- ka_kolekce_polozky.idp, no foreign key: a removed dish stays on the order
    name        VARCHAR(200) NOT NULL,
    price       DECIMAL(10,2) NOT NULL,
    quantity    SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY ix_preorder_items_order (preorder_id),
    KEY ix_preorder_items_item (item_id),
    CONSTRAINT fk_preorder_items_order FOREIGN KEY (preorder_id) REFERENCES ka_preorders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- One row per slot that ever had an order: placing an order locks its row (INSERT … ON DUPLICATE KEY UPDATE, one statement), so two visitors never
-- both get the last place of a slot. Holds no data of its own.
CREATE TABLE ka_preorder_slots (
    pickup_day  DATE NOT NULL,
    pickup_time CHAR(5) CHARACTER SET ascii NOT NULL,
    PRIMARY KEY (pickup_day, pickup_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- What happened to a pre-order, with who did it: shown in the detail.
CREATE TABLE ka_preorder_log (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    preorder_id INT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL,
    user_id     INT UNSIGNED NULL,                                     -- ka_uzivatele.idu; NULL = the customer or the site
    action      VARCHAR(20) CHARACTER SET ascii NOT NULL,              -- created | status | handed | cancelled | edited
    detail      VARCHAR(200) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY ix_preorder_log_order (preorder_id, created_at),
    CONSTRAINT fk_preorder_log_order FOREIGN KEY (preorder_id) REFERENCES ka_preorders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
