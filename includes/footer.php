        </main>

        <footer class="px-3 px-lg-4 py-3 border-top border-secondary-subtle small text-secondary d-flex flex-wrap justify-content-between gap-2">
            <span><?= e(get_setting('app_name', DEFAULT_APP_NAME)) ?> &copy; <?= date('Y') ?></span>
            <span>Personal IPTV Management Platform</span>
        </footer>
    </div>
</div>

<div id="toastContainer" class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1090;"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
<?php if (!empty($extraScripts)): ?>
    <?= $extraScripts ?>
<?php endif; ?>
</body>
</html>
