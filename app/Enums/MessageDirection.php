<?php

namespace App\Enums;

enum MessageDirection: string
{
    case In = 'in';       // a mail from the customer
    case Out = 'out';     // a mail the platform sent (receipt or answer)
    case Note = 'note';   // internal note, never sent
}
