<?php

namespace App\Services\Checkout;

use DomainException;

/** The e-mail address already has a login: the buyer must log in first, so nobody can order into someone else's account. */
final class AccountExists extends DomainException {}
