-- BAIT: the "ศิษย์เก่า" menu: ศิษย์เก่าดีเด่น and บัณฑิตกิตติมศักดิ์ (admin: ศิษย์เก่า).
-- Run once in phpMyAdmin (SQL tab); safe to run again. Until it is run the two pages say "ยังไม่มีข้อมูล".
-- Holds only what the faculty publishes to honour a person (name, photo, degree, positions, public achievements):
-- no birth date, address, ID number, phone or other private data (PDPA).

CREATE TABLE IF NOT EXISTS alumni (
  alumni_id     int(11) NOT NULL AUTO_INCREMENT,
  kind          varchar(20) NOT NULL DEFAULT 'outstanding',  -- outstanding = ศิษย์เก่าดีเด่น, honorary = บัณฑิตกิตติมศักดิ์
  award_year    smallint(6) NOT NULL,                         -- ปีการศึกษา (พ.ศ.) the honour belongs to: the pages group by it
  grad_year     smallint(6) DEFAULT NULL,                     -- ปีการศึกษาที่จบจากคณะ (ศิษย์เก่าดีเด่น)
  prefix        varchar(100) NOT NULL DEFAULT '',             -- คำนำหน้า / ยศ / ตำแหน่งทางวิชาการ
  full_name     varchar(255) NOT NULL,
  degree        varchar(255) NOT NULL DEFAULT '',             -- วุฒิการศึกษา / ปริญญาที่ได้รับ
  major         varchar(255) NOT NULL DEFAULT '',             -- สาขาวิชา
  award_title   varchar(255) NOT NULL DEFAULT '',             -- รางวัล / ด้านที่ได้รับการยกย่อง
  image         varchar(255) DEFAULT NULL,
  achievements  text DEFAULT NULL,                            -- ผลงานเด่น: one per line
  citation      text DEFAULT NULL,                            -- คำประกาศเกียรติคุณ
  news_url      varchar(500) DEFAULT NULL,                    -- ลิงก์ข่าวที่เกี่ยวข้อง
  consent_given tinyint(1) NOT NULL DEFAULT 0,                -- admin only: ได้รับความยินยอมให้เผยแพร่ชื่อและภาพแล้ว (never shown on the website)
  consent_date  date DEFAULT NULL,                            -- admin only: วันที่ได้รับความยินยอม
  display_order int(11) NOT NULL DEFAULT 0,
  is_active     tinyint(1) NOT NULL DEFAULT 1,
  created_at    timestamp NOT NULL DEFAULT current_timestamp(),
  updated_at    timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (alumni_id),
  KEY idx_kind_year (kind, award_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- (an early local copy of this table had a free-text consent_note in place of consent_given / consent_date)
ALTER TABLE alumni ADD COLUMN IF NOT EXISTS consent_given tinyint(1) NOT NULL DEFAULT 0 AFTER news_url;
ALTER TABLE alumni ADD COLUMN IF NOT EXISTS consent_date date DEFAULT NULL AFTER consent_given;
ALTER TABLE alumni DROP COLUMN IF EXISTS consent_note;

-- ตำแหน่งงาน: a person can have several
CREATE TABLE IF NOT EXISTS alumni_positions (
  position_id   int(11) NOT NULL AUTO_INCREMENT,
  alumni_id     int(11) NOT NULL,
  position      varchar(255) NOT NULL,
  organization  varchar(255) NOT NULL DEFAULT '',
  sort_order    int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (position_id),
  KEY idx_alumni (alumni_id),
  CONSTRAINT fk_alumni_positions FOREIGN KEY (alumni_id) REFERENCES alumni (alumni_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ภาพพิธี / กิจกรรม
CREATE TABLE IF NOT EXISTS alumni_photos (
  photo_id      int(11) NOT NULL AUTO_INCREMENT,
  alumni_id     int(11) NOT NULL,
  image         varchar(255) NOT NULL,
  sort_order    int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (photo_id),
  KEY idx_alumni (alumni_id),
  CONSTRAINT fk_alumni_photos FOREIGN KEY (alumni_id) REFERENCES alumni (alumni_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
