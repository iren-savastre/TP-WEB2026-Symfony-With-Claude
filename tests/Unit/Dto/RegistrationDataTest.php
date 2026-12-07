<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\RegistrationData;
use PHPUnit\Framework\TestCase;

final class RegistrationDataTest extends TestCase
{
    public function testEmailEstRogneEtMisEnMinuscules(): void
    {
        $donnees = new RegistrationData();
        $donnees->email = '  Camille@Example.COM ';

        self::assertSame('camille@example.com', $donnees->email);
    }
}
