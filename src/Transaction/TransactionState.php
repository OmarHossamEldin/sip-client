<?php

namespace Reneknox\Sip\Transaction;

enum TransactionState
{
    case Calling;
    case Trying;
    case Proceeding;
    case Accepted;
    case Completed;
    case Confirmed;
    case Terminated;
}
