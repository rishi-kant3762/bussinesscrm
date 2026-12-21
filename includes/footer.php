</main>
</div>
<script src="<?= url('assets/vendor/jquery/jquery.min.js') ?>"></script>
<script src="<?= url('assets/vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= url('assets/vendor/sweetalert2/sweetalert2.all.min.js') ?>"></script>
<?php foreach ($scripts ?? [] as $s): ?>
<script src="<?= url($s) ?>"></script>
<?php endforeach; ?>
<script src="<?= url('assets/js/app.js') ?>"></script>
</body>
</html>
