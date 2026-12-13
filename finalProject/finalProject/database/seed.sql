-- AI Contribution: 40%
-- Independent Contribution: 60%
--
-- AI-assisted sections:
-- - Table design and SQL scripts.
--
-- Independently developed:
-- - Built on the weekly lab outline code and refactored into this MVC structure.
-- - Approving the database design, setting up the database locally and on the school server.

-- SAMPLE DATA for development and demos only. Replace with the owner's real products.
SET NAMES utf8mb4;

INSERT IGNORE INTO brands (id, name, slug) VALUES
 (1,'Sample Brand A','sample-brand-a'),(2,'Sample Brand B','sample-brand-b'),(3,'Sample Brand C','sample-brand-c');

INSERT IGNORE INTO categories (id, parent_id, name, slug, sort_order) VALUES
 (1,NULL,'Face care','face-care',1),(2,NULL,'Body care','body-care',2),(3,NULL,'Supplements','supplements',3),
 (4,1,'Serums','serums',1),(5,2,'Lotions','lotions',1),(6,2,'Body oils','body-oils',2);

INSERT IGNORE INTO products (id, brand_id, category_id, name, slug, description, ingredients, how_to_use) VALUES
 (1,1,4,'Brightening Vitamin C Serum','brightening-vitamin-c-serum','A lightweight daily serum that helps even the look of skin tone.','Water, Vitamin C, Glycerin, Hyaluronic Acid.','Apply 3 to 4 drops to clean skin in the morning, then use sunscreen.'),
 (2,1,4,'Hydrating Hyaluronic Serum','hydrating-hyaluronic-serum','A water-light serum for dry or tight-feeling skin.','Water, Hyaluronic Acid, Glycerin, Panthenol.','Apply to damp skin morning and evening, then moisturise.'),
 (3,2,5,'Shea Body Lotion','shea-body-lotion','A rich everyday lotion for dry skin, available in two sizes.','Water, Shea Butter, Glycerin, Cetyl Alcohol.','Massage into skin after bathing.'),
 (4,2,5,'Glow Body Lotion','glow-body-lotion','A light lotion with a soft, even finish, in several shades.','Water, Glycerin, Mica, Shea Butter.','Apply evenly over clean, dry skin.'),
 (5,3,6,'Radiance Body Oil','radiance-body-oil','A fast-absorbing oil that leaves skin soft and glowing.','Sweet Almond Oil, Jojoba Oil, Vitamin E.','Warm a few drops in your palms and smooth over damp skin.'),
 (6,3,1,'Gentle Foaming Cleanser','gentle-foaming-cleanser','A mild cleanser for daily use on all skin types.','Water, Glycerin, Coco-Glucoside, Panthenol.','Massage onto wet skin, then rinse.'),
 (7,1,3,'Daily Collagen Supplement','daily-collagen-supplement','A daily supplement, 30 servings per tub.','See product label.','Follow the directions on the label.'),
 (8,2,4,'Niacinamide Clarifying Serum','niacinamide-clarifying-serum','A serum aimed at the look of uneven texture and visible pores.','Water, Niacinamide, Zinc PCA, Glycerin.','Apply a few drops after cleansing, morning or evening.');

INSERT IGNORE INTO product_variants (id, product_id, label, sku, price, low_stock_threshold) VALUES
 (1,1,'30 ml','VC-30',120.00,3),(2,1,'50 ml','VC-50',180.00,3),
 (3,2,'30 ml','HA-30',110.00,3),
 (4,3,'250 ml','SBL-250',65.00,4),(5,3,'500 ml','SBL-500',110.00,4),
 (6,4,'Light','GBL-LT',85.00,3),(7,4,'Medium','GBL-MD',85.00,3),(8,4,'Deep','GBL-DP',85.00,3),
 (9,5,'100 ml','RBO-100',95.00,3),
 (10,6,'150 ml','GFC-150',70.00,3),
 (11,7,'30 servings','DCS-30',250.00,2),
 (12,8,'30 ml','NC-30',100.00,3);

-- Variant 3 has only an expired batch (hidden from sale), variant 5 is out of stock, variant 8 is low.
INSERT IGNORE INTO stock_batches (id, variant_id, batch_code, expiry_date, qty_received, qty_remaining) VALUES
 (1,1,'B-VC-1',DATE_ADD(CURRENT_DATE, INTERVAL 14 MONTH),20,12),
 (2,2,'B-VC-2',DATE_ADD(CURRENT_DATE, INTERVAL 14 MONTH),10,6),
 (3,3,'B-HA-1',DATE_SUB(CURRENT_DATE, INTERVAL 10 DAY),8,8),
 (4,4,'B-SBL-1',DATE_ADD(CURRENT_DATE, INTERVAL 20 MONTH),25,18),
 (5,5,'B-SBL-2',DATE_ADD(CURRENT_DATE, INTERVAL 20 MONTH),10,0),
 (6,6,'B-GBL-1',DATE_ADD(CURRENT_DATE, INTERVAL 18 MONTH),10,9),
 (7,7,'B-GBL-2',DATE_ADD(CURRENT_DATE, INTERVAL 18 MONTH),10,7),
 (8,8,'B-GBL-3',DATE_ADD(CURRENT_DATE, INTERVAL 18 MONTH),10,2),
 (9,9,'B-RBO-1',DATE_ADD(CURRENT_DATE, INTERVAL 12 MONTH),15,11),
 (10,10,'B-GFC-1',DATE_ADD(CURRENT_DATE, INTERVAL 16 MONTH),15,13),
 (11,11,'B-DCS-1',DATE_ADD(CURRENT_DATE, INTERVAL 9 MONTH),6,5),
 (12,12,'B-NC-1',DATE_ADD(CURRENT_DATE, INTERVAL 15 MONTH),12,10);

INSERT IGNORE INTO skin_attributes (type, name, slug) VALUES
 ('skin_type','Oily','oily'),('skin_type','Dry','dry'),('skin_type','Combination','combination'),
 ('skin_type','Normal','normal'),('skin_type','Sensitive','sensitive'),
 ('concern','Acne and breakouts','acne'),('concern','Dark spots','dark-spots'),('concern','Dryness','dryness'),('concern','Dullness','dullness'),
 ('goal','Even skin tone','even-tone'),('goal','Deep hydration','hydration'),
 ('ingredient_flag','Contains fragrance','fragrance'),('ingredient_flag','Contains vitamin C','vitamin-c'),
 ('ingredient_flag','Contains retinoids','retinoids'),('ingredient_flag','Contains AHA or BHA acids','acids');
-- Sample skin quiz tags for the sample products (the owner sets real ones on each product's admin page)
INSERT IGNORE INTO product_skin_attributes (product_id, attribute_id)
SELECT t.product_id, a.id FROM (
  SELECT 1 AS product_id, 'dark-spots' AS slug UNION ALL SELECT 1, 'dullness' UNION ALL SELECT 1, 'even-tone' UNION ALL SELECT 1, 'vitamin-c'
  UNION ALL SELECT 2, 'dryness' UNION ALL SELECT 2, 'hydration' UNION ALL SELECT 2, 'dry' UNION ALL SELECT 2, 'normal' UNION ALL SELECT 2, 'sensitive'
  UNION ALL SELECT 3, 'dryness' UNION ALL SELECT 3, 'hydration'
  UNION ALL SELECT 4, 'dullness' UNION ALL SELECT 4, 'fragrance'
  UNION ALL SELECT 5, 'dryness' UNION ALL SELECT 5, 'dullness' UNION ALL SELECT 5, 'fragrance'
  UNION ALL SELECT 6, 'acne'
  UNION ALL SELECT 8, 'acne' UNION ALL SELECT 8, 'oily' UNION ALL SELECT 8, 'combination'
) t JOIN skin_attributes a ON a.slug = t.slug;
 