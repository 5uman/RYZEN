<footer class="site-footer" id="contact">
    <div class="container">
        <div class="row gy-4">
            <div class="col-lg-5">
                <a class="brand text-white text-decoration-none" href="<?= $baseUrl ?>/index.php">
                    <img class="footer-logo" src="<?= $baseUrl ?>/assets/images/rescuemind-logo.jpeg" alt="RescueMind — Emergency Response &amp; Disaster Management">
                </a>
                <p class="mt-3 footer-copy">Smarter disaster reporting and coordinated emergency response for Nepal.</p>
            </div>
            <div class="col-6 col-lg-3">
                <h2 class="footer-heading">Platform</h2>
                <a href="<?= $baseUrl ?>/index.php#about">About</a>
                <a href="<?= $baseUrl ?>/index.php#features">Features</a>
                <a href="<?= $baseUrl ?>/index.php#disasters">Disaster categories</a>
                <a href="<?= $baseUrl ?>/volunteers/register.php">Offer help</a>
                <a href="<?= $baseUrl ?>/missing-persons/index.php">Missing persons</a>
                <a href="<?= $baseUrl ?>/help/nearby.php">Find nearby help</a>
            </div>
            <div class="col-6 col-lg-4">
                <h2 class="footer-heading">Emergency information</h2>
                <p class="footer-copy mb-2">For immediate danger, contact Nepal's local emergency services.</p>
                <a href="tel:112">Emergency line: 112</a>
            </div>
        </div>
        <hr>
        <p class="mb-0 small text-white-50">&copy; <?= date('Y') ?> RescueMind. Built for responsible disaster response.</p>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $baseUrl ?>/assets/js/app.js"></script>
</body>
</html>
