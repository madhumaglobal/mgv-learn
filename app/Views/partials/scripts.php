<?php
/**
 * Shared scripts partial for all Pankh LMS layouts.
 */
?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="<?= base_url('assets/js/pankh.js') ?>?v=<?= (int) @filemtime(FCPATH . 'assets/js/pankh.js') ?>" defer></script>
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>

<?= $this->renderSection('scripts') ?>
