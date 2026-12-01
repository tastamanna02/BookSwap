<?php
/**
 * Shared Footer Partial
 *
 * Closes <main>, renders small footer text, loads Bootstrap 5.3 JS bundle
 * from jsDelivr, loads assets/js/app.js, and loads an optional $pageScript.
 */

declare(strict_types=1);
?>
</main>

<div id="toast-container" class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1090;" aria-live="polite" aria-atomic="true"></div>

<footer class="bg-white border-top py-3 mt-auto">
    <div class="container text-center text-muted">
        <small>BookSwap &mdash; Student-to-Student Book Exchange &bull; No Money Involved</small>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
        crossorigin="anonymous"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
<?php if (isset($pageScript) && is_string($pageScript) && $pageScript !== ''): ?>
    <script src="<?= e(url($pageScript)) ?>"></script>
<?php endif; ?>
<?php if (isset($pageScripts) && is_array($pageScripts)): ?>
    <?php foreach ($pageScripts as $scriptPath): ?>
        <?php if (is_string($scriptPath) && $scriptPath !== ''): ?>
            <?php $resolvedSrc = preg_match('#^https?://#i', $scriptPath) === 1 ? $scriptPath : url($scriptPath); ?>
            <script src="<?= e($resolvedSrc) ?>"></script>
        <?php endif; ?>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>
