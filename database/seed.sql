-- UniSwap - Realistic Seed Data
-- JECRC University, Jaipur (BCA Final Semester Project)
-- Admin: admin@uniswap.local / Admin@123
-- Students: Student@123

SET FOREIGN_KEY_CHECKS = 0;

-- 1. Insert Categories
INSERT INTO categories (id, name, slug, icon, depreciation_rate_per_year, description) VALUES
(1, 'Furniture', 'furniture', 'bi-lamp', 0.15, 'Study tables, chairs, bookshelves, plastic chairs, and room organizers'),
(2, 'Kitchen & Utensils', 'kitchen-utensils', 'bi-cup-hot', 0.18, 'Induction cookware, kettles, plates, cutlery, tiffin boxes, and water bottles'),
(3, 'Electronics', 'electronics', 'bi-laptop', 0.22, 'Monitors, keyboards, headphones, extension boards, calculators, and chargers'),
(4, 'Appliances', 'appliances', 'bi-plug', 0.20, 'Room heaters, coolers, table fans, irons, and sandwich makers'),
(5, 'Books & Study Material', 'books-study-material', 'bi-book', 0.25, 'Textbooks, university syllabus books, reference guides, and handwritten notes'),
(6, 'Bedding & Mattress', 'bedding-mattress', 'bi-box2', 0.20, 'Single bed mattresses, Jaipuri quilts, blankets, pillows, and bedsheets'),
(7, 'Cycles & Vehicles', 'cycles-vehicles', 'bi-bicycle', 0.15, 'Bicycles, campus geared cycles, helmets, and vehicle accessories'),
(8, 'Sports', 'sports', 'bi-dribbble', 0.18, 'Badminton rackets, cricket bats, footballs, gym weights, and yoga mats'),
(9, 'Clothing', 'clothing', 'bi-bag', 0.30, 'Lab coats, college hoodies, ethnic day outfits, and sports jerseys'),
(10, 'Others', 'others', 'bi-grid', 0.20, 'Musical instruments, whiteboards, scientific calculators, and miscellaneous campus gear');

-- 2. Insert Users (1 Admin + 5 Demo Students)
-- Password for admin: Admin@123 -> $2y$12$50X6MXwvWUNmUb.VI85ppuY4EZaQafxQRfiUiRE1bj7dJKXa94YZS
-- Password for students: Student@123 -> $2y$12$BPZ43LSlLej.KmuJVADk4e2N9k8M7sw1aRrP/5zPolYKX3YAtsQEC

INSERT INTO users (id, full_name, email, phone, password_hash, role, university_id_no, course, year, hostel_or_area, city, avatar, email_verified, verification_status, is_blocked, upi_id, created_at) VALUES
(1, 'System Administrator', 'admin@uniswap.local', '9829012345', '$2y$12$50X6MXwvWUNmUb.VI85ppuY4EZaQafxQRfiUiRE1bj7dJKXa94YZS', 'admin', 'JU-ADM-001', 'University Administration', 'Staff', 'Admin Block, JECRC Campus', 'Jaipur', 'assets/img/avatars/admin.png', 1, 'verified', 0, 'admin@uniswap', NOW() - INTERVAL 90 DAY),
(2, 'Aarav Sharma', 'aarav.sharma@jecrcu.edu.in', '9829123456', '$2y$12$BPZ43LSlLej.KmuJVADk4e2N9k8M7sw1aRrP/5zPolYKX3YAtsQEC', 'student', 'JU-2023-BCA-042', 'BCA', '3rd Year', 'Boys Hostel Block B, Room 214', 'Jaipur', 'assets/img/avatars/user1.png', 1, 'verified', 0, 'aarav@okhdfcbank', NOW() - INTERVAL 60 DAY),
(3, 'Priya Patel', 'priya.patel@jecrcu.edu.in', '9829234567', '$2y$12$BPZ43LSlLej.KmuJVADk4e2N9k8M7sw1aRrP/5zPolYKX3YAtsQEC', 'student', 'JU-2023-BTECH-115', 'B.Tech CSE', '3rd Year', 'Girls Hostel Block A, Room 108', 'Jaipur', 'assets/img/avatars/user2.png', 1, 'verified', 0, 'priya@okaxis', NOW() - INTERVAL 50 DAY),
(4, 'Rohan Verma', 'rohan.verma@jecrcu.edu.in', '9829345678', '$2y$12$BPZ43LSlLej.KmuJVADk4e2N9k8M7sw1aRrP/5zPolYKX3YAtsQEC', 'student', 'JU-2024-BBA-089', 'BBA', '2nd Year', 'Sitapura PG, Near Gate 2', 'Jaipur', 'assets/img/avatars/user3.png', 1, 'verified', 0, 'rohan@paytm', NOW() - INTERVAL 40 DAY),
(5, 'Ananya Gupta', 'ananya.gupta@jecrcu.edu.in', '9829456789', '$2y$12$BPZ43LSlLej.KmuJVADk4e2N9k8M7sw1aRrP/5zPolYKX3YAtsQEC', 'student', 'JU-2022-MCA-014', 'MCA', 'Final Year', 'Girls Hostel Block B, Room 302', 'Jaipur', 'assets/img/avatars/user4.png', 1, 'verified', 0, 'ananya@oksbi', NOW() - INTERVAL 35 DAY),
(6, 'Vikram Singh', 'vikram.singh@jecrcu.edu.in', '9829567890', '$2y$12$BPZ43LSlLej.KmuJVADk4e2N9k8M7sw1aRrP/5zPolYKX3YAtsQEC', 'student', 'JU-2025-BCA-102', 'BCA', '1st Year', 'Boys Hostel Block C, Room 105', 'Jaipur', 'assets/img/avatars/user5.png', 1, 'pending', 0, 'vikram@upi', NOW() - INTERVAL 5 DAY);

-- 3. Student Verifications
INSERT INTO student_verifications (id, user_id, id_card_image, university_email, status, admin_note, reviewed_by, reviewed_at, created_at) VALUES
(1, 2, 'uploads/id_cards/demo_id_aarav.jpg', 'aarav.sharma@jecrcu.edu.in', 'verified', 'ID Card validated against JECRC BCA Roll List 2023.', 1, NOW() - INTERVAL 59 DAY, NOW() - INTERVAL 60 DAY),
(2, 3, 'uploads/id_cards/demo_id_priya.jpg', 'priya.patel@jecrcu.edu.in', 'verified', 'Verified B.Tech CSE student registration.', 1, NOW() - INTERVAL 49 DAY, NOW() - INTERVAL 50 DAY),
(3, 4, 'uploads/id_cards/demo_id_rohan.jpg', 'rohan.verma@jecrcu.edu.in', 'verified', 'BBA identity card verified.', 1, NOW() - INTERVAL 39 DAY, NOW() - INTERVAL 40 DAY),
(4, 5, 'uploads/id_cards/demo_id_ananya.jpg', 'ananya.gupta@jecrcu.edu.in', 'verified', 'MCA department records cross-checked.', 1, NOW() - INTERVAL 34 DAY, NOW() - INTERVAL 35 DAY),
(5, 6, 'uploads/id_cards/demo_id_vikram.jpg', 'vikram.singh@jecrcu.edu.in', 'pending', NULL, NULL, NULL, NOW() - INTERVAL 5 DAY);

-- 4. Products (26 realistic campus marketplace items)
INSERT INTO products (id, seller_id, category_id, title, description, price, claimed_original_price, original_price_status, purchase_year, `condition`, campus_location, city, status, views, created_at) VALUES
-- Cycles & Vehicles
(1, 2, 7, 'Hero Sprint 26T Single Speed Mountain Cycle', 'Smooth running bicycle used for daily campus commute between Hostel Block B and Engineering block. Features brand new rear brake pads and front basket. Selling as I am graduating this semester.', 3800.00, 7200.00, 'verified', 2023, 'good', 'Hostel Block B Parking', 'Jaipur', 'available', 142, NOW() - INTERVAL 12 DAY),
(2, 3, 7, 'Hercules Roadeo Hardliner Geared Hybrid Cycle', '21-speed Shimano gear bicycle with dual disc brakes and front suspension. Serviced last month at Sitapura cycle hub. Includes combination cable lock and high-intensity LED front light.', 4500.00, 11500.00, 'verified', 2023, 'good', 'Girls Hostel A Gate', 'Jaipur', 'available', 198, NOW() - INTERVAL 18 DAY),

-- Furniture
(3, 4, 1, 'Engineered Wood Study Table with 3 Shelves', 'Sturdy wooden desk with dedicated storage racks for textbooks and laptop charger dock. In pristine condition with no scratches. Perfect for hostel rooms.', 2200.00, 4800.00, 'verified', 2024, 'like_new', 'Sitapura PG Gate 2', 'Jaipur', 'available', 85, NOW() - INTERVAL 8 DAY),
(4, 5, 1, 'Ergonomic High-Back Mesh Revolving Office Chair', 'Adjustable height executive desk chair with breathable mesh back and lumbar support. All 5 castor wheels roll smoothly. Extremely comfortable for long coding sessions.', 1850.00, 4200.00, 'verified', 2023, 'good', 'Girls Hostel Block B', 'Jaipur', 'available', 114, NOW() - INTERVAL 15 DAY),
(5, 2, 1, 'Foldable Bedside Laptop Table with Tablet Slot', 'Compact wooden portable study bed table with cup holder and device groove. Foldable steel legs make it easy to pack.', 450.00, 999.00, 'unverified', 2024, 'like_new', 'Hostel Block B Room 214', 'Jaipur', 'available', 62, NOW() - INTERVAL 6 DAY),
(6, 3, 1, '4-Tier Wooden Bookshelf / Multi-utility Rack', 'Lightweight engineered wood shelf suitable for organizing course textbooks, binders, and stationery.', 1200.00, 2600.00, 'unverified', 2023, 'good', 'Girls Hostel Block A', 'Jaipur', 'available', 78, NOW() - INTERVAL 22 DAY),

-- Kitchen & Utensils
(7, 4, 2, 'Prestige 3L Hard Anodized Pressure Cooker & Kadhai Set', 'Induction compatible pressure cooker and non-stick kadhai with glass lid. Clean and well-maintained for hostel cooking.', 900.00, 2400.00, 'verified', 2023, 'good', 'Sitapura PG Kitchenette', 'Jaipur', 'available', 95, NOW() - INTERVAL 9 DAY),
(8, 5, 2, 'Stainless Steel 24-Piece Dinner Set for Hostelers', 'Complete stainless steel plate, bowl, glass, and spoon set. Food grade, rust-free, heavy gauge.', 750.00, 1800.00, 'unverified', 2023, 'good', 'Girls Hostel Block B', 'Jaipur', 'available', 43, NOW() - INTERVAL 14 DAY),
(9, 2, 2, 'Heavy Duty Water Dispenser Stand & 20L Bubble Can', 'Floor standing metal water jar rack along with sanitized 20-litre water dispenser bottle.', 350.00, 850.00, 'unverified', 2024, 'like_new', 'Hostel Block B', 'Jaipur', 'available', 51, NOW() - INTERVAL 4 DAY),

-- Electronics
(10, 3, 3, 'Dell 24-inch Full HD IPS Anti-Glare Monitor (SE2422H)', 'Crisp 1080p 75Hz display with HDMI and VGA ports, AMD FreeSync support. Comes in original carton box with HDMI cable and power adapter. Zero dead pixels.', 5400.00, 11999.00, 'verified', 2023, 'like_new', 'JECRC Central Library Plaza', 'Jaipur', 'available', 230, NOW() - INTERVAL 5 DAY),
(11, 4, 3, 'HP Wireless Keyboard and Optical Mouse Combo CS10', 'Quiet spill-resistant wireless keyboard and 1600 DPI mouse with single USB nano-receiver. Fresh Duracell batteries included.', 750.00, 1699.00, 'verified', 2024, 'like_new', 'Campus Cafeteria', 'Jaipur', 'available', 89, NOW() - INTERVAL 7 DAY),
(12, 5, 3, 'Boat Rockerz 450 On-Ear Bluetooth Headphones', 'Wireless headphones with 40mm dynamic drivers, 15-hour playback, cozy ear cushions, and auxiliary cable option.', 850.00, 1999.00, 'unverified', 2023, 'good', 'Girls Hostel B Lawn', 'Jaipur', 'available', 167, NOW() - INTERVAL 11 DAY),

-- Appliances
(13, 2, 4, 'Philips HD4928/01 2100-Watt Induction Cooktop', 'Electromagnetic induction stove with auto-off timer, Indian cooking preset menus, and cool-touch surface. Bill and warranty card available.', 1400.00, 3495.00, 'verified', 2023, 'good', 'Boys Hostel Block B Common Area', 'Jaipur', 'available', 175, NOW() - INTERVAL 13 DAY),
(14, 3, 4, 'Bajaj Popular 1.5L Stainless Steel Electric Kettle', 'Fast boiling concealed element electric kettle. Automatic shut-off mechanism prevents dry heating. Essential for Maggi and tea.', 550.00, 1250.00, 'verified', 2024, 'like_new', 'Girls Hostel Block A Reception', 'Jaipur', 'available', 132, NOW() - INTERVAL 10 DAY),
(15, 4, 4, 'Havells Quartz Room Heater 800W Dual Rods', 'Energy efficient winter room heater with safety tip-over switch and carrying handle. Kept in pristine condition.', 850.00, 1950.00, 'unverified', 2023, 'good', 'Sitapura Near Campus', 'Jaipur', 'available', 98, NOW() - INTERVAL 20 DAY),
(16, 5, 4, 'Pigeon 750W Non-Stick Sandwich Toaster & Grill', 'Easy-clean non-stick grill plates with power indicator lights. Perfect for hostel breakfast snacks.', 550.00, 1395.00, 'unverified', 2024, 'like_new', 'Girls Hostel Block B', 'Jaipur', 'available', 76, NOW() - INTERVAL 16 DAY),

-- Books & Study Material
(17, 2, 5, 'Database System Concepts (7th Edition) by Silberschatz & Korth', 'Prescribed reference book for BCA and B.Tech CSE Database course. Clean pages with no ink markings or highlights.', 480.00, 1150.00, 'verified', 2023, 'like_new', 'JECRC Central Library Stairs', 'Jaipur', 'available', 110, NOW() - INTERVAL 25 DAY),
(18, 3, 5, 'Core Java: An Integrated Approach by Dr. R. Nageswara Rao', 'Comprehensive Java programming reference book for BCA 4th/5th semester exam preparation. Highly recommended for interviews.', 350.00, 750.00, 'unverified', 2023, 'good', 'Girls Hostel A', 'Jaipur', 'available', 84, NOW() - INTERVAL 19 DAY),
(19, 4, 5, 'BCA Final Year Major Project Guide & 5-Year Solved Papers Bundle', 'Collection of previous question papers, model answers, and viva preparation notes bound in spiral format.', 250.00, 600.00, 'unverified', 2024, 'good', 'Academic Block 3 Cafeteria', 'Jaipur', 'available', 145, NOW() - INTERVAL 3 DAY),

-- Bedding & Mattress
(20, 5, 6, 'Sleepwell 4-inch High Density Single Bed Foam Mattress', 'Comfortable single bed mattress (72x36 inches) with protective zipper washable cover. No sagging.', 1600.00, 4200.00, 'verified', 2023, 'good', 'Girls Hostel Block B Room 302', 'Jaipur', 'available', 120, NOW() - INTERVAL 21 DAY),
(21, 2, 6, 'Traditional Jaipuri Cotton Quilt (Single Razai)', 'Lightweight yet very warm authentic Jaipuri block-printed cotton razai. Clean and dry-cleaned.', 650.00, 1600.00, 'unverified', 2023, 'good', 'Boys Hostel Block B', 'Jaipur', 'available', 68, NOW() - INTERVAL 17 DAY),

-- Sports
(22, 3, 8, 'Yonex Muscle Power 29 Light Badminton Racket Pair with Cover', 'Pair of graphite shaft lightweight rackets strung with BG65 strings. Comes with dual carrying case and a tube of 3 shuttlecocks.', 1100.00, 2800.00, 'verified', 2024, 'like_new', 'JECRC Indoor Sports Complex', 'Jaipur', 'available', 156, NOW() - INTERVAL 8 DAY),
(23, 4, 8, 'Cosco FIFA Approved Football & Double Action Hand Pump', 'Size 5 rubber molded durable football suitable for grass and turf play. Holds air pressure perfectly.', 450.00, 1100.00, 'unverified', 2024, 'good', 'Main Football Ground', 'Jaipur', 'available', 73, NOW() - INTERVAL 14 DAY),

-- Clothing
(24, 5, 9, 'Official JECRC University Navy Blue Winter Hoodie (Size M)', 'Thick fleece lined hoodie with varsity collegiate embroidery. Worn only a few times during fest season.', 600.00, 1400.00, 'unverified', 2024, 'like_new', 'Girls Hostel Block B', 'Jaipur', 'available', 88, NOW() - INTERVAL 2 DAY),

-- Others
(25, 2, 10, 'Framed Magnetic Whiteboard (2x3 Feet) with Marker & Duster', 'Wall mountable dry erase board for exam planning, algorithms, and study routines. Marker and magnetic eraser included.', 350.00, 850.00, 'unverified', 2024, 'good', 'Boys Hostel Block B', 'Jaipur', 'available', 59, NOW() - INTERVAL 9 DAY),
(26, 3, 10, 'Juarez Acoustic Guitar 38 Inch with Padded Bag & Picks', 'Sunburst cutaway wooden acoustic guitar with strap, replacement string set, and pitch tuner. Rich sound quality.', 2400.00, 5200.00, 'verified', 2023, 'like_new', 'Amphitheatre Central Lawn', 'Jaipur', 'available', 215, NOW() - INTERVAL 1 DAY);

-- 5. Product Images
INSERT INTO product_images (id, product_id, image_path, thumbnail_path, is_primary, sort_order) VALUES
(1, 1, 'assets/img/demo/cycle_1.jpg', 'assets/img/demo/thumb_cycle_1.jpg', 1, 1),
(2, 2, 'assets/img/demo/cycle_2.jpg', 'assets/img/demo/thumb_cycle_2.jpg', 1, 1),
(3, 3, 'assets/img/demo/desk_1.jpg', 'assets/img/demo/thumb_desk_1.jpg', 1, 1),
(4, 4, 'assets/img/demo/chair_1.jpg', 'assets/img/demo/thumb_chair_1.jpg', 1, 1),
(5, 5, 'assets/img/demo/laptop_table.jpg', 'assets/img/demo/thumb_laptop_table.jpg', 1, 1),
(6, 6, 'assets/img/demo/bookshelf.jpg', 'assets/img/demo/thumb_bookshelf.jpg', 1, 1),
(7, 7, 'assets/img/demo/cooker.jpg', 'assets/img/demo/thumb_cooker.jpg', 1, 1),
(8, 8, 'assets/img/demo/dinner_set.jpg', 'assets/img/demo/thumb_dinner_set.jpg', 1, 1),
(9, 9, 'assets/img/demo/water_can.jpg', 'assets/img/demo/thumb_water_can.jpg', 1, 1),
(10, 10, 'assets/img/demo/monitor.jpg', 'assets/img/demo/thumb_monitor.jpg', 1, 1),
(11, 11, 'assets/img/demo/keyboard.jpg', 'assets/img/demo/thumb_keyboard.jpg', 1, 1),
(12, 12, 'assets/img/demo/headphones.jpg', 'assets/img/demo/thumb_headphones.jpg', 1, 1),
(13, 13, 'assets/img/demo/induction.jpg', 'assets/img/demo/thumb_induction.jpg', 1, 1),
(14, 14, 'assets/img/demo/kettle.jpg', 'assets/img/demo/thumb_kettle.jpg', 1, 1),
(15, 15, 'assets/img/demo/heater.jpg', 'assets/img/demo/thumb_heater.jpg', 1, 1),
(16, 16, 'assets/img/demo/toaster.jpg', 'assets/img/demo/thumb_toaster.jpg', 1, 1),
(17, 17, 'assets/img/demo/book_db.jpg', 'assets/img/demo/thumb_book_db.jpg', 1, 1),
(18, 18, 'assets/img/demo/book_java.jpg', 'assets/img/demo/thumb_book_java.jpg', 1, 1),
(19, 19, 'assets/img/demo/book_bca.jpg', 'assets/img/demo/thumb_book_bca.jpg', 1, 1),
(20, 20, 'assets/img/demo/mattress.jpg', 'assets/img/demo/thumb_mattress.jpg', 1, 1),
(21, 21, 'assets/img/demo/razai.jpg', 'assets/img/demo/thumb_razai.jpg', 1, 1),
(22, 22, 'assets/img/demo/badminton.jpg', 'assets/img/demo/thumb_badminton.jpg', 1, 1),
(23, 23, 'assets/img/demo/football.jpg', 'assets/img/demo/thumb_football.jpg', 1, 1),
(24, 24, 'assets/img/demo/hoodie.jpg', 'assets/img/demo/thumb_hoodie.jpg', 1, 1),
(25, 25, 'assets/img/demo/whiteboard.jpg', 'assets/img/demo/thumb_whiteboard.jpg', 1, 1),
(26, 26, 'assets/img/demo/guitar.jpg', 'assets/img/demo/thumb_guitar.jpg', 1, 1);

-- 6. Purchase Proofs
INSERT INTO purchase_proofs (id, product_id, file_path, proof_type, verified_by_admin, admin_note, reviewed_by, reviewed_at, created_at) VALUES
(1, 1, 'uploads/proofs/bill_cycle_1.pdf', 'invoice', 1, 'Verified Amazon India tax invoice dated July 2023.', 1, NOW() - INTERVAL 11 DAY, NOW() - INTERVAL 12 DAY),
(2, 2, 'uploads/proofs/bill_cycle_2.pdf', 'bill', 1, 'Verified retail bill from Jaipur Cycle Store.', 1, NOW() - INTERVAL 17 DAY, NOW() - INTERVAL 18 DAY),
(3, 3, 'uploads/proofs/bill_desk_1.pdf', 'invoice', 1, 'Verified Flipkart invoice with GSTIN.', 1, NOW() - INTERVAL 7 DAY, NOW() - INTERVAL 8 DAY),
(4, 4, 'uploads/proofs/bill_chair_1.pdf', 'invoice', 1, 'Verified online order invoice.', 1, NOW() - INTERVAL 14 DAY, NOW() - INTERVAL 15 DAY),
(5, 7, 'uploads/proofs/bill_cooker.pdf', 'bill', 1, 'Prestige retail showroom cash memo verified.', 1, NOW() - INTERVAL 8 DAY, NOW() - INTERVAL 9 DAY),
(6, 10, 'uploads/proofs/bill_monitor.pdf', 'invoice', 1, 'Dell authorized dealer tax receipt verified.', 1, NOW() - INTERVAL 4 DAY, NOW() - INTERVAL 5 DAY),
(7, 11, 'uploads/proofs/bill_keyboard.pdf', 'invoice', 1, 'HP store bill confirmed.', 1, NOW() - INTERVAL 6 DAY, NOW() - INTERVAL 7 DAY),
(8, 13, 'uploads/proofs/bill_induction.pdf', 'warranty', 1, 'Philips appliance warranty card & receipt verified.', 1, NOW() - INTERVAL 12 DAY, NOW() - INTERVAL 13 DAY),
(9, 14, 'uploads/proofs/bill_kettle.pdf', 'bill', 1, 'Bajaj retail cash receipt verified.', 1, NOW() - INTERVAL 9 DAY, NOW() - INTERVAL 10 DAY),
(10, 17, 'uploads/proofs/bill_korth.pdf', 'bill', 1, 'University campus bookstore cash memo verified.', 1, NOW() - INTERVAL 24 DAY, NOW() - INTERVAL 25 DAY),
(11, 20, 'uploads/proofs/bill_mattress.pdf', 'bill', 1, 'Sleepwell retail invoice verified.', 1, NOW() - INTERVAL 20 DAY, NOW() - INTERVAL 21 DAY),
(12, 22, 'uploads/proofs/bill_yonex.pdf', 'bill', 1, 'Decathlon sports invoice verified.', 1, NOW() - INTERVAL 7 DAY, NOW() - INTERVAL 8 DAY),
(13, 26, 'uploads/proofs/bill_guitar.pdf', 'invoice', 1, 'Amazon invoice verified.', 1, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 1 DAY);

-- 7. Product History (Illustrating previous transactions & historical pricing)
INSERT INTO product_history (id, product_id, from_user_id, to_user_id, sale_price, source, proof_id, recorded_at) VALUES
(1, 1, NULL, 2, 7200.00, 'external_declared', 1, '2023-07-15 11:20:00'),
(2, 2, NULL, 3, 11500.00, 'external_declared', 2, '2023-08-10 16:45:00'),
(3, 3, NULL, 4, 4800.00, 'external_declared', 3, '2024-01-20 10:15:00'),
(4, 4, NULL, 5, 4200.00, 'external_declared', 4, '2023-09-05 14:30:00'),
(5, 7, NULL, 4, 2400.00, 'external_declared', 5, '2023-03-12 18:00:00'),
(6, 10, NULL, 3, 11999.00, 'external_declared', 6, '2023-11-25 12:00:00'),
(7, 13, NULL, 2, 3495.00, 'external_declared', 8, '2023-06-18 15:30:00'),
(8, 17, NULL, 2, 1150.00, 'external_declared', 10, '2023-02-10 11:00:00'),
(9, 26, NULL, 3, 5200.00, 'external_declared', 13, '2023-10-14 17:15:00');

-- 8. Sample Conversations & Messages
INSERT INTO conversations (id, product_id, buyer_id, seller_id, created_at) VALUES
(1, 1, 3, 2, NOW() - INTERVAL 5 DAY),
(2, 10, 4, 3, NOW() - INTERVAL 3 DAY),
(3, 13, 5, 2, NOW() - INTERVAL 2 DAY);

INSERT INTO messages (id, conversation_id, sender_id, body, is_read, created_at) VALUES
(1, 1, 3, 'Hi Aarav, is this Hero Sprint cycle still available on campus?', 1, NOW() - INTERVAL 5 DAY + INTERVAL 10 MINUTE),
(2, 1, 2, 'Hello Priya! Yes, it is parked near Hostel B. You are welcome to take a test ride.', 1, NOW() - INTERVAL 5 DAY + INTERVAL 25 MINUTE),
(3, 1, 3, 'Can you do ₹3,500? I can pick it up tomorrow evening.', 1, NOW() - INTERVAL 5 DAY + INTERVAL 35 MINUTE),
(4, 1, 2, 'Sure, ₹3,500 sounds fair for a fellow JECRCian. Let’s meet at the parking lot.', 1, NOW() - INTERVAL 5 DAY + INTERVAL 45 MINUTE),

(5, 2, 4, 'Hello! Does the Dell monitor have any backlight bleeding or scratch on the screen?', 1, NOW() - INTERVAL 3 DAY + INTERVAL 5 MINUTE),
(6, 2, 3, 'Hi Rohan! No defects at all, screen is 100% clean. You can check it with your laptop.', 1, NOW() - INTERVAL 3 DAY + INTERVAL 12 MINUTE),

(7, 3, 5, 'Is the Philips induction compatible with all steel pots?', 0, NOW() - INTERVAL 2 DAY + INTERVAL 20 MINUTE);

-- 9. Sample Orders (Demonstrating completed, held escrow, and meetup workflows)
INSERT INTO orders (id, order_number, product_id, buyer_id, seller_id, amount, payment_method, payment_status, order_status, meetup_location, meetup_time, utr_number, buyer_confirmed_at, seller_confirmed_at, created_at, completed_at) VALUES
(1, 'ORD-202610-001', 11, 2, 4, 750.00, 'upi_qr', 'paid', 'completed', 'Campus Cafeteria Table 4', 'Yesterday at 4:30 PM', 'UTR429188472911', NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 1 DAY),
(2, 'ORD-202610-002', 14, 5, 3, 550.00, 'cash_on_meetup', 'paid', 'completed', 'Girls Hostel Block A Reception', 'Today at 11:00 AM', NULL, NOW() - INTERVAL 4 HOUR, NOW() - INTERVAL 4 HOUR, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 4 HOUR);

-- 10. Sample Payments
INSERT INTO payments (id, order_id, gateway, gateway_order_id, gateway_payment_id, gateway_signature, amount, status, raw_response, created_at) VALUES
(1, 1, 'upi_qr', 'UPI-ORD-001', 'PAY-UPI-98214', NULL, 750.00, 'SUCCESS', '{"method":"upi","utr":"UTR429188472911","vpa":"rohan@paytm"}', NOW() - INTERVAL 2 DAY),
(2, 2, 'cash_on_meetup', 'CASH-ORD-002', 'PAY-CASH-1102', NULL, 550.00, 'SUCCESS', '{"method":"cash","note":"Cash received in person at campus"}', NOW() - INTERVAL 1 DAY);

-- 11. Sample Reviews
INSERT INTO reviews (id, order_id, reviewer_id, reviewee_id, rating, comment, created_at) VALUES
(1, 1, 2, 4, 5, 'Keyboard and mouse were in brand new condition! Rohan handed it over promptly at the cafeteria. Great senior!', NOW() - INTERVAL 1 DAY),
(2, 2, 5, 3, 5, 'Priya was very polite and the electric kettle works like a charm. Highly recommend buying from her!', NOW() - INTERVAL 3 HOUR);

-- 12. Wishlists
INSERT INTO wishlists (user_id, product_id, created_at) VALUES
(2, 10, NOW() - INTERVAL 3 DAY),
(2, 26, NOW() - INTERVAL 1 DAY),
(3, 1, NOW() - INTERVAL 4 DAY),
(4, 2, NOW() - INTERVAL 2 DAY),
(5, 7, NOW() - INTERVAL 6 DAY);

-- 13. Sample Notifications
INSERT INTO notifications (id, user_id, type, message, link, is_read, created_at) VALUES
(1, 2, 'system', 'Welcome to UniSwap! Your JECRC Student ID has been verified.', 'student/verification.php', 1, NOW() - INTERVAL 59 DAY),
(2, 3, 'system', 'Welcome to UniSwap! Your JECRC Student ID has been verified.', 'student/verification.php', 1, NOW() - INTERVAL 49 DAY),
(3, 2, 'order', 'Congratulations! Your order ORD-202610-001 has been marked completed.', 'orders/invoice.php?order_id=1', 1, NOW() - INTERVAL 1 DAY),
(4, 2, 'chat', 'New message from Priya Patel regarding Hero Sprint Cycle.', 'chat/conversation.php?id=1', 1, NOW() - INTERVAL 5 DAY),
(5, 2, 'price_drop', 'Price drop alert: Juarez Acoustic Guitar is now available at ₹2,400.', 'products/view.php?id=26', 0, NOW() - INTERVAL 1 HOUR);

-- 14. Activity Log
INSERT INTO activity_log (user_id, action, ip, user_agent, created_at) VALUES
(1, 'Admin Login', '127.0.0.1', 'Mozilla/5.0 Chrome/130.0', NOW() - INTERVAL 1 HOUR),
(2, 'Created Product Listing #1', '127.0.0.1', 'Mozilla/5.0 Chrome/130.0', NOW() - INTERVAL 12 DAY),
(3, 'Uploaded Student ID Card', '127.0.0.1', 'Mozilla/5.0 Chrome/130.0', NOW() - INTERVAL 50 DAY);

SET FOREIGN_KEY_CHECKS = 1;
