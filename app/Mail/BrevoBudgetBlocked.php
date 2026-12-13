<?php
namespace App\Mail;

use Symfony\Component\Mailer\Exception\TransportException;

/** No provider request was made. Distinct from an ambiguous delivery outcome. */
final class BrevoBudgetBlocked extends TransportException {}
