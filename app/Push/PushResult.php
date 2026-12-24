<?php

namespace App\Push;

enum PushResult
{
    case Sent;
    case Failed;
    /** Das Gerät hat die Adresse aufgegeben */
    case Gone;
}
