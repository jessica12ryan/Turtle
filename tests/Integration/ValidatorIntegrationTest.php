<?php

namespace Tests\Integration;

use App\Core\Validator;

final class ValidatorIntegrationTest extends IntegrationTestCase
{
    public function testRulesPassAndFail(): void
    {
        $v = new Validator();
        $ok = $v->validate([
            'name' => 'Alice',
            'email' => 'a@example.com',
            'age' => '20',
            'when' => '2026-05-07',
            'role' => 'admin',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'amount' => '1.50',
        ], [
            'name' => 'required|min:2|max:50',
            'email' => 'required|email',
            'age' => 'numeric',
            'when' => 'date',
            'role' => 'in:admin,tenant',
            'password' => 'confirmed|min:8',
            'amount' => 'numeric|min:0.01|max:999.99',
        ]);
        self::assertTrue($ok);
        self::assertFalse($v->hasErrors());
        self::assertNull($v->firstError('name'));

        $v2 = new Validator();
        $ok2 = $v2->validate([
            'name' => '',
            'email' => 'bad',
            'age' => 'x',
            'when' => '2026-02-30',
            'role' => 'nope',
            'password' => 'secret123',
            'password_confirmation' => 'zzz',
            'amount' => '0.00',
        ], [
            'name' => 'required',
            'email' => 'email',
            'age' => 'numeric',
            'when' => 'date',
            'role' => 'in:admin,tenant',
            'password' => 'confirmed',
            'amount' => 'numeric|min:0.01',
        ]);
        self::assertFalse($ok2);
        self::assertTrue($v2->hasErrors());
        self::assertNotNull($v2->firstError('name'));
        self::assertNotEmpty($v2->errors());
    }

    public function testUniqueAndExistsRules(): void
    {
        $id = $this->insertUser('exists@example.com', 'admin');

        $v = new Validator();
        $ok = $v->validate(['email' => 'exists@example.com'], ['email' => 'unique:users,email']);
        self::assertFalse($ok);

        $v2 = new Validator();
        $ok2 = $v2->validate(['email' => 'exists@example.com'], ['email' => "unique:users,email,$id"]);
        self::assertTrue($ok2);

        $v3 = new Validator();
        $ok3 = $v3->validate(['email' => 'exists@example.com'], ['email' => 'exists:users,email']);
        self::assertTrue($ok3);

        $v4 = new Validator();
        $ok4 = $v4->validate(['email' => 'missing@example.com'], ['email' => 'exists:users,email']);
        self::assertFalse($ok4);
    }
}
