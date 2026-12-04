</main>

<footer class="footer-uniswap">
    <div class="container-xl">
        <div class="row g-4">
            <!-- Brand & Campus Bio -->
            <div class="col-lg-4 col-md-6">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <div class="brand-icon-box" style="width:34px; height:34px; font-size:1rem;">
                        <i class="bi bi-arrow-left-right"></i>
                    </div>
                    <span class="fs-4 fw-bold text-white">Uni<span style="color:var(--accent-400);">Swap</span></span>
                </div>
                <p class="small text-secondary mb-3">
                    A dedicated peer-to-peer second-hand marketplace empowering students of <strong>JECRC University, Jaipur</strong> to buy and sell pre-loved campus essentials with transparent algorithmic pricing.
                </p>
                <div class="d-flex align-items-center gap-2 small text-muted">
                    <i class="bi bi-geo-alt-fill text-danger"></i>
                    <span>Plot No. IS-2036 to 2039, Ramchandrapura Industrial Area, Vidhani, Jaipur, Rajasthan 303905</span>
                </div>
            </div>

            <!-- Quick Links -->
            <div class="col-lg-2 col-md-6 col-6">
                <h6 class="text-white fw-bold mb-3">Marketplace</h6>
                <ul class="list-unstyled small d-flex flex-direction-column flex-column gap-2">
                    <li><a href="<?= url('products/browse.php') ?>">Browse All Items</a></li>
                    <li><a href="<?= url('products/create.php') ?>">Sell on Campus</a></li>
                    <li><a href="<?= url('products/browse.php?filter=verified_seller') ?>">Verified Sellers</a></li>
                    <li><a href="<?= url('products/browse.php?filter=has_proof') ?>">Verified Invoices</a></li>
                    <li><a href="<?= url('student/wishlist.php') ?>">Saved Wishlist</a></li>
                </ul>
            </div>

            <!-- Student Support -->
            <div class="col-lg-3 col-md-6 col-6">
                <h6 class="text-white fw-bold mb-3">Student Hub</h6>
                <ul class="list-unstyled small d-flex flex-direction-column flex-column gap-2">
                    <li><a href="<?= url('student/verification.php') ?>">ID Verification</a></li>
                    <li><a href="<?= url('about.php') ?>">About the Project</a></li>
                    <li><a href="<?= url('faq.php') ?>">Campus FAQ</a></li>
                    <li><a href="<?= url('contact.php') ?>">Contact Support</a></li>
                    <li><a href="<?= url('index.php#safety-tips') ?>">Safe Meetup Zones</a></li>
                </ul>
            </div>

            <!-- Project Credentials & Tech Stack -->
            <div class="col-lg-3 col-md-6">
                <h6 class="text-white fw-bold mb-3">Academic Major Project</h6>
                <div class="p-3 rounded-3" style="background:#1e293b; border: 1px solid #334155;">
                    <div class="small text-white fw-semibold mb-1">BCA Final Semester (2026)</div>
                    <div class="small text-muted mb-2">Faculty of IT & Computer Application</div>
                    <div class="badge bg-indigo-900 text-indigo-200 border border-indigo-700 mb-2" style="background:#312e81; color:#c7d2fe; border-color:#4338ca;">PHP 8.2 • MySQL • Bootstrap 5</div>
                    <div class="text-secondary" style="font-size:0.75rem;">Verified Student Escrow & Dynamic Price Transparency Engine</div>
                </div>
            </div>
        </div>

        <div class="footer-bottom d-flex flex-wrap justify-content-between align-items-center gap-3 small">
            <div>
                &copy; <?= date('Y') ?> UniSwap. Built for JECRC University students. All rights reserved.
            </div>
            <div class="d-flex gap-3">
                <a href="<?= url('terms.php') ?>" class="text-secondary text-decoration-none">Terms of Service</a>
                <a href="<?= url('privacy.php') ?>" class="text-secondary text-decoration-none">Privacy Policy</a>
                <a href="<?= url('contact.php') ?>" class="text-secondary text-decoration-none">Campus Helpdesk</a>
            </div>
        </div>
    </div>
</footer>

<!-- Core Bootstrap 5.3 & App JavaScript -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= asset('assets/js/app.js') ?>"></script>

<?php if (isset($extraScripts) && is_array($extraScripts)): ?>
    <?php foreach ($extraScripts as $script): ?>
        <script src="<?= $script ?>"></script>
    <?php endforeach; ?>
<?php endif; ?>

</body>
</html>
