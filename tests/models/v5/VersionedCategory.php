<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

class VersionedCategory extends Category
{
    use RaisesItsVersion;
}
