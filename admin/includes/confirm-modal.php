<!-- Modal konfirmasi bersama (pengganti confirm() native yang tak muncul di sebagian browser) -->
<div class="modal fade" id="confirmActionModal" tabindex="-1" aria-hidden="true" data-testid="confirm-modal">
  <div class="modal-dialog modal-sm modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header py-2"><h6 class="modal-title" id="confirmActionTitle"><?= t('Konfirmasi') ?></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= t('Tutup') ?>"></button></div>
      <div class="modal-body py-2 small" id="confirmActionBody"></div>
      <div class="modal-footer py-1">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal"><?= t('Batal') ?></button>
        <button type="button" class="btn btn-sm btn-danger" id="confirmActionYes" data-testid="confirm-yes"><?= t('Ya, lanjutkan') ?></button>
      </div>
    </div>
  </div>
</div>
<script>
(function(){
  var pendingForm = null, pendingBtn = null;
  window.askConfirm = function(form, btn, message, title){
    pendingForm = form; pendingBtn = btn;
    document.getElementById('confirmActionBody').textContent = message || '';
    document.getElementById('confirmActionTitle').textContent = title || '<?= t('Konfirmasi') ?>';
    var m = bootstrap.Modal.getOrCreateInstance(document.getElementById('confirmActionModal'));
    m.show();
    return false;
  };
  document.getElementById('confirmActionYes').addEventListener('click', function(){
    var m = bootstrap.Modal.getInstance(document.getElementById('confirmActionModal'));
    if(m) m.hide();
    if(pendingForm){
      // submit tanpa memicu ulang handler confirm (form.requestSubmit dengan submitter)
      if(pendingBtn && pendingBtn.name){ var h=document.createElement('input'); h.type='hidden'; h.name=pendingBtn.name; h.value=pendingBtn.value; pendingForm.appendChild(h); }
      pendingForm.submit();
    }
  });
  // Intercept semua form bertanda data-confirm: batalkan submit native, tampilkan modal
  document.addEventListener('submit', function(e){
    var form = e.target;
    if(!form || !form.hasAttribute('data-confirm')) return;
    if(form.dataset.confirmed === '1') return;
    e.preventDefault();
    var msg = form.getAttribute('data-confirm');
    pendingForm = form; pendingBtn = e.submitter || null;
    document.getElementById('confirmActionBody').textContent = msg;
    document.getElementById('confirmActionTitle').textContent = form.getAttribute('data-confirm-title') || '<?= t('Konfirmasi') ?>';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('confirmActionModal')).show();
  }, true);
  document.getElementById('confirmActionYes').addEventListener('click', function(){
    if(pendingForm){ pendingForm.dataset.confirmed = '1'; var f = pendingForm; pendingForm = null; f.submit(); }
  });
})();
</script>
