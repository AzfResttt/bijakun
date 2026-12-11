  </div><!-- /.main -->
</div><!-- /.shell -->

<div id="toast" class="toast" role="status" aria-live="polite"></div>

<script>window.BJ = <?= bj_payload($user, $bjExtra ?? []) ?>;</script>
<script src="<?= asset('assets/js/app.js') ?>"></script>
</body>
</html>
