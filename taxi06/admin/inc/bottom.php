    </div>
  </div>
</div>
<!-- Media library picker -->
<div class="modal fade" id="mediaModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-images"></i> Choose an image</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div class="media-grid">
    <?php foreach (media_library() as $m): ?>
      <button type="button" class="media-item" data-src="<?= e($m) ?>" style="background-image:url('<?= e(admin_media($m)) ?>')"><span><?= e(basename($m)) ?></span></button>
    <?php endforeach; ?>
  </div><p class="small text-muted mt-3 mb-0">Upload new images from any image field or the Media Library page.</p></div>
</div></div></div>
<script src="../assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/admin.js?v=1"></script>
</body></html>
