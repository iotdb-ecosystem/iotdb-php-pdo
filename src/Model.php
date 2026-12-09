<?php

declare(strict_types=1);

namespace IoTDB\PdoStyle;

enum Model: string
{
    case TREE = 'tree';
    case TABLE = 'table';
}
