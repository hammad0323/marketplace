  </main>
  <footer class="admin-footer">&copy; <?= date('Y') ?> <?= e(setting('site_name')) ?> &middot; Form Portal v<?= e(APP_VERSION) ?></footer>
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/select2/4.1.0-rc.0/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.all.min.js"></script>
<script>window.FB_ADMIN = <?= json_encode(['base' => BASE_URL, 'ajax' => url('admin/ajax.php'), 'csrf' => csrf_token(), 'flash' => take_flashes()], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;</script>
<script src="<?= e(asset('js/admin.js')) ?>"></script>
<?= $extraFoot ?? '' ?>
</body>
</html>
