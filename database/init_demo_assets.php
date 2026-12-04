<?php
/**
 * UniSwap - Demo Assets Generator
 * Creates realistic graphical assets for demo products, avatars, student ID cards, and mock proofs
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI execution only.');
}

$rootDir = realpath(__DIR__ . '/..');

// 1. Ensure target directories exist
$dirs = [
    $rootDir . '/uploads/id_cards',
    $rootDir . '/uploads/proofs',
    $rootDir . '/uploads/products',
    $rootDir . '/uploads/avatars',
    $rootDir . '/assets/img/demo',
    $rootDir . '/assets/img/avatars'
];

foreach ($dirs as $d) {
    if (!is_dir($d)) {
        @mkdir($d, 0755, true);
    }
}

// 2. Demo Student ID Cards
$idCards = [
    'demo_id_aarav.jpg'  => ['Aarav Sharma', 'JU-2023-BCA-042', 'BCA 3rd Year'],
    'demo_id_priya.jpg'  => ['Priya Patel', 'JU-2023-BTECH-115', 'B.Tech CSE 3rd Year'],
    'demo_id_rohan.jpg'  => ['Rohan Verma', 'JU-2024-BBA-089', 'BBA 2nd Year'],
    'demo_id_ananya.jpg' => ['Ananya Gupta', 'JU-2022-MCA-014', 'MCA Final Year'],
    'demo_id_vikram.jpg' => ['Vikram Singh', 'JU-2025-BCA-102', 'BCA 1st Year']
];

foreach ($idCards as $filename => $info) {
    $img = imagecreatetruecolor(600, 360);
    $bg = imagecolorallocate($img, 248, 250, 252);
    imagefilledrectangle($img, 0, 0, 600, 360, $bg);

    // Top Header Banner
    $banner = imagecolorallocate($img, 55, 48, 163); // Indigo-800
    imagefilledrectangle($img, 0, 0, 600, 75, $banner);

    // Accent line
    $accent = imagecolorallocate($img, 13, 148, 136); // Teal-600
    imagefilledrectangle($img, 0, 75, 600, 80, $accent);

    $white = imagecolorallocate($img, 255, 255, 255);
    $dark = imagecolorallocate($img, 15, 23, 42);
    $muted = imagecolorallocate($img, 100, 116, 139);

    imagestring($img, 5, 24, 28, 'JECRC UNIVERSITY, JAIPUR', $white);
    imagestring($img, 3, 24, 50, 'STUDENT IDENTITY & REGISTRATION CARD', $white);

    // Photo placeholder box
    $photoBox = imagecolorallocate($img, 226, 232, 240);
    imagefilledrectangle($img, 30, 110, 160, 260, $photoBox);
    imagestring($img, 4, 60, 175, 'STUDENT', $muted);
    imagestring($img, 4, 65, 195, 'PHOTO', $muted);

    // Student details
    imagestring($img, 5, 190, 120, 'Name: ' . $info[0], $dark);
    imagestring($img, 4, 190, 155, 'Student ID: ' . $info[1], $dark);
    imagestring($img, 4, 190, 185, 'Program: ' . $info[2], $dark);
    imagestring($img, 3, 190, 215, 'Campus: Sitapura Industrial Area, Jaipur', $muted);
    imagestring($img, 3, 190, 235, 'Validity: Academic Year 2025-2026', $muted);

    // Seal badge
    $badge = imagecolorallocate($img, 16, 185, 129); // Green
    imagefilledellipse($img, 520, 280, 70, 70, $badge);
    imagestring($img, 2, 498, 273, 'VALID', $white);

    imagejpeg($img, $rootDir . '/uploads/id_cards/' . $filename, 90);
    imagedestroy($img);
}

// 3. Demo Purchase Proofs (Valid PDFs)
$proofs = [
    'bill_cycle_1.pdf', 'bill_cycle_2.pdf', 'bill_desk_1.pdf', 'bill_chair_1.pdf',
    'bill_cooker.pdf', 'bill_monitor.pdf', 'bill_keyboard.pdf', 'bill_induction.pdf',
    'bill_kettle.pdf', 'bill_korth.pdf', 'bill_mattress.pdf', 'bill_yonex.pdf', 'bill_guitar.pdf'
];

$pdfContent = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Count 1/Kids[3 0 R]>>endobj 3 0 obj<</Type/Page/MediaBox[0 0 612 792]/Parent 2 0 R/Resources<<>>>>endobj\nxref\n0 4\n0000000000 65535 f\n0000000010 00000 n\n0000000060 00000 n\n0000000117 00000 n\ntrailer<</Size 4/Root 1 0 R>>\nstartxref\n200\n%%EOF";

foreach ($proofs as $p) {
    file_put_contents($rootDir . '/uploads/proofs/' . $p, $pdfContent);
}

// 4. Demo Avatars
$avatars = [
    'admin.png' => ['ADM', [55, 48, 163]],
    'user1.png' => ['AS', [13, 148, 136]],
    'user2.png' => ['PP', [217, 70, 239]],
    'user3.png' => ['RV', [245, 158, 11]],
    'user4.png' => ['AG', [59, 130, 246]],
    'user5.png' => ['VS', [100, 116, 139]]
];

foreach ($avatars as $name => $spec) {
    $img = imagecreatetruecolor(180, 180);
    $bg = imagecolorallocate($img, $spec[1][0], $spec[1][1], $spec[1][2]);
    imagefilledrectangle($img, 0, 0, 180, 180, $bg);
    $text = imagecolorallocate($img, 255, 255, 255);
    imagestring($img, 5, 75, 80, $spec[0], $text);
    imagepng($img, $rootDir . '/assets/img/avatars/' . $name);
    imagedestroy($img);
}

// 5. Demo Product Images for all 26 demo items
$demoProducts = [
    'cycle_1'      => ['Hero Sprint Mountain Bike', [45, 55, 72]],
    'cycle_2'      => ['Hercules Roadeo Geared Bike', [39, 103, 73]],
    'desk_1'       => ['Study Desk & Book Rack', [136, 84, 53]],
    'chair_1'      => ['Mesh Revolving Office Chair', [44, 82, 130]],
    'laptop_table' => ['Foldable Bed Laptop Table', [160, 90, 44]],
    'bookshelf'    => ['4-Tier Wooden Bookshelf', [113, 75, 46]],
    'cooker'       => ['Prestige Cooker & Kadhai', [155, 44, 44]],
    'dinner_set'   => ['Stainless Steel Dinner Set', [107, 114, 128]],
    'water_can'    => ['Water Dispenser & Can', [37, 99, 235]],
    'monitor'      => ['Dell 24-Inch IPS Monitor', [30, 41, 59]],
    'keyboard'     => ['HP Wireless Keyboard Combo', [51, 65, 85]],
    'headphones'   => ['Boat Rockerz 450 Headset', [225, 29, 72]],
    'induction'    => ['Philips Induction Cooktop', [17, 24, 39]],
    'kettle'       => ['Bajaj 1.5L Electric Kettle', [75, 85, 99]],
    'heater'       => ['Havells Room Quartz Heater', [217, 119, 6]],
    'toaster'      => ['Pigeon Sandwich Toaster', [220, 38, 38]],
    'book_db'      => ['DBMS Concepts by Korth', [2, 132, 199]],
    'book_java'    => ['Core Java Programming Book', [234, 88, 12]],
    'book_bca'     => ['BCA Major Project Question Bank', [124, 58, 237]],
    'mattress'     => ['Sleepwell Foam Mattress', [79, 70, 229]],
    'razai'        => ['Jaipuri Block Print Razai', [180, 83, 9]],
    'badminton'    => ['Yonex Badminton Racket Set', [16, 185, 129]],
    'football'     => ['Cosco Football & Pump', [22, 101, 52]],
    'hoodie'       => ['JECRC University Navy Hoodie', [30, 58, 138]],
    'whiteboard'   => ['Magnetic Whiteboard 2x3ft', [203, 213, 225]],
    'guitar'       => ['Juarez Acoustic Wooden Guitar', [146, 64, 14]]
];

foreach ($demoProducts as $key => $prod) {
    // Main image (800x600)
    $img = imagecreatetruecolor(800, 600);
    $bg = imagecolorallocate($img, $prod[1][0], $prod[1][1], $prod[1][2]);
    imagefilledrectangle($img, 0, 0, 800, 600, $bg);

    // Decorative inner card
    $inner = imagecolorallocate($img, min(255, $prod[1][0] + 30), min(255, $prod[1][1] + 30), min(255, $prod[1][2] + 30));
    imagefilledrectangle($img, 40, 40, 760, 560, $inner);

    $white = imagecolorallocate($img, 255, 255, 255);
    $amber = imagecolorallocate($img, 251, 191, 36);

    imagestring($img, 5, 70, 80, 'UNISWAP VERIFIED LISTING', $amber);
    imagestring($img, 5, 70, 250, $prod[0], $white);
    imagestring($img, 4, 70, 290, 'JECRC University Campus Marketplace', $white);
    imagestring($img, 3, 70, 480, 'Authentic Student-to-Student Second Hand Gear', $white);

    $mainPath = $rootDir . '/assets/img/demo/' . $key . '.jpg';
    imagejpeg($img, $mainPath, 88);

    // Thumbnail (400x300)
    $thumb = imagecreatetruecolor(400, 300);
    imagecopyresampled($thumb, $img, 0, 0, 0, 0, 400, 300, 800, 600);
    $thumbPath = $rootDir . '/assets/img/demo/thumb_' . $key . '.jpg';
    imagejpeg($thumb, $thumbPath, 85);

    imagedestroy($thumb);
    imagedestroy($img);
}

echo "All demo assets, ID cards, proofs, and product photos initialized successfully!\n";
