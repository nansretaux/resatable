<?php
/**
 * Change le statut de la démo et affiche un lien de validation de mail pour Camille (ne supprime rien).
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/resatable/.dev/demo-status.php open|gm_open|draft|closed
 */

use Resatable\Events;
use Resatable\Logins;
use Resatable\People;

$status      = $args[0] ?? 'open';
$e           = Events::get_by_slug( 'demo' );
$e['status'] = in_array( $status, Events::STATUSES, true ) ? $status : 'open';
$e           = Events::save( $e, $e['id'] );
echo 'STATUS=' . $e['status'] . "\n";
echo 'LK=' . Logins::link_token( (int) $e['id'], People::by_pseudo( (int) $e['id'], 'Camille' ) ) . "\n";
