<?php

namespace Tests\Unit;

use Tests\TestCase;

final class ApplicationDnrMatchTest extends TestCase
{
    public function testExactMatchIsCaseAndPunctuationInsensitive(): void
    {
        $matches = application_dnr_matches(
            ['primary_applicant' => ['first_name' => 'John', 'middle_names' => '', 'last_name' => 'Doe']],
            [['id' => 1, 'name' => 'DOE, JOHN']],
            'exact_partial'
        );

        self::assertCount(1, $matches);
        self::assertSame('exact', $matches[0]['severity']);
        self::assertSame('primary', $matches[0]['role']);
    }

    public function testMiddleNameDifferenceIsPartialMatch(): void
    {
        $matches = application_dnr_matches(
            ['primary_applicant' => ['first_name' => 'John', 'middle_names' => 'Michael', 'last_name' => 'Doe']],
            [['id' => 2, 'name' => 'John Doe']],
            'exact_partial'
        );

        self::assertCount(1, $matches);
        self::assertSame('partial', $matches[0]['severity']);
    }

    public function testOtherTenantMatchIsReturnedWithRole(): void
    {
        $matches = application_dnr_matches(
            [
                'primary_applicant' => ['first_name' => 'Jane', 'last_name' => 'Unrelated'],
                'other_tenants' => [
                    ['first_name' => 'Bob', 'middle_names' => '', 'last_name' => 'Smith'],
                ],
            ],
            [['id' => 3, 'name' => 'Smith, Bob']],
            'exact_partial'
        );

        self::assertCount(1, $matches);
        self::assertSame('exact', $matches[0]['severity']);
        self::assertSame('other_tenant', $matches[0]['role']);
        self::assertSame('Bob Smith', $matches[0]['person_name']);
    }

    public function testSingleTokenOverlapDoesNotMatch(): void
    {
        $matches = application_dnr_matches(
            ['primary_applicant' => ['first_name' => 'John', 'last_name' => 'Smith']],
            [['id' => 4, 'name' => 'Smith']],
            'exact_partial'
        );

        self::assertSame([], $matches);
    }

    public function testDifferentPersonSameLastNameDoesNotMatch(): void
    {
        $matches = application_dnr_matches(
            ['primary_applicant' => ['first_name' => 'John', 'last_name' => 'Smith']],
            [['id' => 5, 'name' => 'Jane Smith']],
            'exact_partial'
        );

        self::assertSame([], $matches);
    }

    public function testExactModeSuppressesPartialMatches(): void
    {
        $matches = application_dnr_matches(
            ['primary_applicant' => ['first_name' => 'John', 'middle_names' => 'Michael', 'last_name' => 'Doe']],
            [['id' => 6, 'name' => 'John Doe']],
            'exact'
        );

        self::assertSame([], $matches);
    }

    public function testOffModeReturnsNoMatches(): void
    {
        $matches = application_dnr_matches(
            ['primary_applicant' => ['first_name' => 'John', 'last_name' => 'Doe']],
            [['id' => 7, 'name' => 'John Doe']],
            'off'
        );

        self::assertSame([], $matches);
    }

    public function testHighestSeverityPrefersExact(): void
    {
        $matches = [
            ['severity' => 'partial'],
            ['severity' => 'exact'],
        ];

        self::assertSame('exact', application_dnr_highest_severity($matches));
        self::assertSame('partial', application_dnr_highest_severity([['severity' => 'partial']]));
        self::assertNull(application_dnr_highest_severity([]));
    }
}
