<?php

namespace App\Owner;

/**
 * Trasa dla Właściciela: zmienia dane, wysyła coś na zewnątrz albo pokazuje Stan usług.
 * Gościa OwnerAccess odsyła na logowanie, zanim kontroler cokolwiek zrobi.
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class OwnerOnly
{
}
