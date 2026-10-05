<?php
/** Insignia de estado de una publicación. @var string $status */
$enum = \App\Enums\ListingStatus::tryFrom($status);
?>
<span class="badge-<?= $enum ? $enum->tone() : 'neutral' ?>"><?= esc($enum ? $enum->label() : $status) ?></span>
