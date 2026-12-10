<?php
// File: includes/footer.php
if (!isset($siteSettings)) {
    $siteSettings = get_settings_map($pdo);
}
?>
<footer class="bvd-footer">
    <div class="container bvd-footer-grid">
        <div>
            <div class="bvd-brand" style="margin-bottom:10px;">
                <span class="bvd-brand-mark" aria-hidden="true"></span>
                <span class="bvd-brand-text">
                    <strong>Bella Vista</strong>
                    <small>DINING</small>
                </span>
            </div>
            <p class="bvd-footer-tagline"><?= e($siteSettings['tagline']) ?></p>
            <p class="bvd-footer-copy"><?= e($siteSettings['address']) ?></p>
        </div>

        <div>
            <h4>Explore</h4>
            <ul class="bvd-footer-list">
                <li><a href="/bella-vista-dining/index.php">Home</a></li>
                <li><a href="/bella-vista-dining/menu.php">Digital Menu</a></li>
                <li><a href="/bella-vista-dining/reservations.php">Table Reservations</a></li>
                <li><a href="/bella-vista-dining/about.php">About Us</a></li>
                <li><a href="/bella-vista-dining/contact.php">Contact &amp; Map</a></li>
            </ul>
        </div>

        <div>
            <h4>Hours &amp; Contact</h4>
            <p class="bvd-footer-copy"><?= e($siteSettings['operating_days']) ?></p>
            <p class="bvd-footer-copy"><?= e($siteSettings['operating_hours']) ?></p>
            <p class="bvd-footer-copy">Phone: <?= e($siteSettings['phone']) ?></p>
            <p class="bvd-footer-copy">Email: <?= e($siteSettings['email']) ?></p>
            <div class="bvd-social-row">
                <a href="https://facebook.com" target="_blank" rel="noopener">Facebook</a>
                <a href="https://instagram.com" target="_blank" rel="noopener">Instagram</a>
            </div>
        </div>
    </div>
    <div class="bvd-footer-bottom">
        <div class="container bvd-footer-bottom-inner">
            <span>&copy; <?= date('Y') ?> <?= e($siteSettings['restaurant_name']) ?>. All rights reserved.</span>
            <span>Santo Tomas, Batangas</span>
        </div>
    </div>
</footer>
<script src="/bella-vista-dining/assets/js/main.js?v=<?= time() ?>"></script>
<script src="/bella-vista-dining/assets/js/cart.js?v=<?= time() ?>"></script>
<script src="/bella-vista-dining/assets/js/reservation.js?v=<?= time() ?>"></script>
</body>
</html>