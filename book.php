<?php
/**
 * Single Book Details, Buy/Offer & Swap Request Page (book.php?id=)
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

(new BookController())->show();
