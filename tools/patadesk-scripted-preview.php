<?php
// Isolated browser fixture: no WordPress, provider or production data.
define('PATADESK_SCRIPTED_PREVIEW',true);
return require __DIR__.'/ticket-simulator-preview.php';
