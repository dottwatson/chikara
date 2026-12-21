<?php

namespace Chikara\Embed;

/**
 * Allowable check stored on an embed extra declaration.
 *
 * Any, All, and Until keep permission and role lists. Superadmin stores empty lists and asks
 * isSuperadmin() at authorization.
 */
enum AllowMethod: string
{
    case Any = 'allowAny';
    case All = 'allowAll';
    case Until = 'allowUntil';
    case Superadmin = 'isSuperadmin';
}
