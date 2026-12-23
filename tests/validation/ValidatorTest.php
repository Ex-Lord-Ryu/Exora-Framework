<?php

declare(strict_types=1);

namespace Exora\Tests\Validation;

use Exora\Database\DatabaseManager;
use Exora\Http\Exception\ValidationException;
use Exora\Http\Message\UploadedFile;
use Exora\Validation\MessageBag;
use Exora\Validation\Rule;
use Exora\Validation\Validator;
use PHPUnit\Framework\TestCase;

class CustomRule implements Rule
{
    public function passes(string $attribute, mixed $value, array $parameters, Validator $validator): bool
    {
        return is_string($value) && str_starts_with($value, 'EX-');
    }

    public function message(): string
    {
        return 'The :attribute must start with EX-.';
    }
}

class ValidatorTest extends TestCase
{
    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $rules
     * @param array<string, string> $messages
     * @param array<string, string> $attributes
     */
    protected function make(array $data, array $rules, array $messages = [], array $attributes = [], string $locale = 'en'): Validator
    {
        return Validator::make($data, $rules, $messages, $attributes, null, $locale);
    }

    public function test_required_and_basic_rules(): void
    {
        $v = $this->make(
            ['name' => 'Alice', 'age' => '30', 'email' => 'alice@example.test', 'active' => '1'],
            ['name' => 'required|string', 'age' => 'required|integer', 'email' => 'required|email', 'active' => 'boolean'],
        );

        $this->assertTrue($v->passes());
        $this->assertSame([], $v->errors()->all());
    }

    public function test_failing_rules_collect_messages(): void
    {
        $v = $this->make(
            ['name' => '', 'age' => 'abc', 'email' => 'not-an-email'],
            ['name' => 'required|string', 'age' => 'integer', 'email' => 'email'],
        );

        $this->assertTrue($v->fails());
        $errors = $v->errors();

        $this->assertTrue($errors->has('name'));
        $this->assertTrue($errors->has('age'));
        $this->assertTrue($errors->has('email'));
        $this->assertStringContainsString('name field is required', (string) $errors->first('name'));
        $this->assertStringContainsString('integer', (string) $errors->first('age'));
        $this->assertStringContainsString('valid email', (string) $errors->first('email'));
    }

    public function test_string_rules_accept_min_max_between_size(): void
    {
        $v = $this->make(
            ['username' => 'ab', 'bio' => str_repeat('x', 300), 'code' => '12345', 'score' => '50'],
            ['username' => 'string|min:3|max:10', 'bio' => 'string|max:255', 'code' => 'digits:5', 'score' => 'numeric|between:10,100'],
        );

        $this->assertTrue($v->fails());
        $this->assertTrue($v->errors()->has('username'));
        $this->assertTrue($v->errors()->has('bio'));
        $this->assertFalse($v->errors()->has('code'));
        $this->assertFalse($v->errors()->has('score'));

        $numeric = $this->make(['age' => '5'], ['age' => 'numeric|min:18']);
        $this->assertTrue($numeric->fails());
        $this->assertStringContainsString('at least 18', (string) $numeric->errors()->first('age'));
    }

    public function test_in_not_in_regex_alpha_and_url(): void
    {
        $v = $this->make(
            ['role' => 'root', 'slug' => 'Bad Slug!', 'site' => 'not a url', 'code' => 'AB-12', 'name' => 'John'],
            ['role' => 'in:user,admin', 'slug' => 'regex:/^[a-z0-9-]+$/', 'site' => 'url', 'code' => 'alpha_dash', 'name' => 'alpha'],
        );

        $this->assertTrue($v->fails());
        $this->assertTrue($v->errors()->has('role'));
        $this->assertTrue($v->errors()->has('slug'));
        $this->assertTrue($v->errors()->has('site'));
        $this->assertFalse($v->errors()->has('code'));
        $this->assertFalse($v->errors()->has('name'));
    }

    public function test_same_different_confirmed_and_compare(): void
    {
        $v = $this->make(
            ['password' => 'secret', 'password_confirmation' => 'secret', 'a' => 'x', 'b' => 'y', 'end' => '2026-01-01', 'start' => '2025-01-01'],
            ['password' => 'confirmed', 'a' => 'different:b', 'end' => 'date|after:start'],
        );

        // "after" is not a built-in rule; remove it for this test.
        $v = $this->make(
            ['password' => 'secret', 'password_confirmation' => 'secret', 'a' => 'x', 'b' => 'y', 'min' => '2', 'max' => '5'],
            ['password' => 'confirmed', 'a' => 'different:b', 'min' => 'gt:max'],
        );

        $this->assertTrue($v->fails());
        $this->assertFalse($v->errors()->has('password'));
        $this->assertFalse($v->errors()->has('a'));
        $this->assertTrue($v->errors()->has('min'));
    }

    public function test_nullable_and_sometimes_and_required_if(): void
    {
        $v = $this->make(
            ['nickname' => null, 'email' => 'a@b.test', 'has_phone' => 'no'],
            ['nickname' => 'nullable|string|min:3', 'email' => 'sometimes|email', 'phone' => 'required_if:has_phone,yes'],
        );

        $this->assertFalse($v->errors()->has('nickname'));
        $this->assertFalse($v->errors()->has('phone'));

        $required = $this->make(['has_phone' => 'yes'], ['phone' => 'required_if:has_phone,yes']);
        $this->assertTrue($required->errors()->has('phone'));

        $optional = $this->make(['email' => 'a@b.test'], ['email' => 'sometimes|email', 'phone' => 'sometimes|string']);
        $this->assertTrue($optional->passes());
    }

    public function test_required_with_and_without_and_unless(): void
    {
        $v = $this->make(
            ['a' => 'x'],
            ['b' => 'required_with:a', 'c' => 'required_without:z', 'd' => 'required_unless:a,y'],
        );

        $this->assertTrue($v->errors()->has('b'));
        $this->assertTrue($v->errors()->has('c'));
        $this->assertTrue($v->errors()->has('d'));

        $passing = $this->make(['a' => 'x', 'b' => 'y', 'z' => '1', 'd' => 'ok'], ['b' => 'required_with:a', 'c' => 'required_without:z', 'd' => 'required_unless:a,y']);
        $this->assertTrue($passing->passes());
    }

    public function test_wildcard_rules_for_arrays(): void
    {
        $v = $this->make(
            ['items' => [['qty' => '2'], ['qty' => 'abc']]],
            ['items' => 'required|array', 'items.*.qty' => 'required|integer'],
        );

        $this->assertTrue($v->fails());
        $this->assertTrue($v->errors()->has('items.1.qty'));
        $this->assertFalse($v->errors()->has('items.0.qty'));
    }

    public function test_distinct_on_array_values(): void
    {
        $v = $this->make(['tags' => ['a', 'b', 'a']], ['tags.*' => 'distinct']);
        $this->assertTrue($v->fails());

        $ok = $this->make(['tags' => ['a', 'b']], ['tags.*' => 'distinct']);
        $this->assertTrue($ok->passes());
    }

    public function test_custom_messages_and_attribute_names(): void
    {
        $v = $this->make(
            ['email' => ''],
            ['email' => 'required'],
            ['email.required' => 'Kami butuh email Anda.'],
            ['email' => 'alamat email'],
        );

        $this->assertSame('Kami butuh email Anda.', $v->errors()->first('email'));
    }

    public function test_indonesian_locale_messages(): void
    {
        $v = $this->make(['email' => 'bad'], ['email' => 'email'], [], [], 'id');

        $this->assertStringContainsString('email yang valid', (string) $v->errors()->first('email'));
    }

    public function test_custom_rule_object_and_closure(): void
    {
        $v = $this->make(
            ['code' => 'NO-1', 'even' => '3'],
            ['code' => [new CustomRule()], 'even' => [function (string $attribute, mixed $value): bool {
                return is_numeric($value) && (int) $value % 2 === 0;
            }]],
        );

        $this->assertTrue($v->fails());
        $this->assertStringContainsString('must start with EX-', (string) $v->errors()->first('code'));
        $this->assertTrue($v->errors()->has('even'));
    }

    public function test_extend_custom_rule_by_name(): void
    {
        $v = $this->make(['code' => 'abc'], ['code' => 'uppercase']);
        $v->extend('uppercase', fn (string $attribute, mixed $value): bool => is_string($value) && strtoupper($value) === $value);

        $this->assertTrue($v->fails());
    }

    public function test_validated_returns_only_rule_keys_and_throws(): void
    {
        $v = $this->make(
            ['name' => 'Alice', 'extra' => 'ignored', 'age' => '30'],
            ['name' => 'required|string', 'age' => 'required|integer'],
        );

        $this->assertSame(['name' => 'Alice', 'age' => '30'], $v->validated());

        $failing = $this->make(['name' => ''], ['name' => 'required']);

        $this->expectException(ValidationException::class);
        $failing->validated();
    }

    public function test_unique_and_exists_rules_with_sqlite(): void
    {
        $manager = new DatabaseManager([
            'default' => 'test',
            'connections' => ['test' => ['driver' => 'sqlite', 'database' => ':memory:']],
        ]);
        $connection = $manager->connection();
        $connection->statement('create table users (id integer primary key autoincrement, email text)');
        $connection->table('users')->insert([['email' => 'taken@test.test'], ['email' => 'other@test.test']]);

        $v = Validator::make(
            ['email' => 'taken@test.test', 'user_id' => 999],
            ['email' => 'unique:users,email', 'user_id' => 'exists:users,id'],
            [],
            [],
            $manager,
        );

        $this->assertTrue($v->fails());
        $this->assertTrue($v->errors()->has('email'));
        $this->assertTrue($v->errors()->has('user_id'));

        $ok = Validator::make(
            ['email' => 'taken@test.test'],
            ['email' => 'unique:users,email,1'],
            [],
            [],
            $manager,
        );
        // id 1 is the taken row, so ignoring id 1 makes it pass.
        $this->assertTrue($ok->passes());
    }

    public function test_file_rules_with_uploaded_file(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'exora');
        file_put_contents($path, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $file = new UploadedFile($path, 'photo.png', 'image/png', 100, UPLOAD_ERR_OK);
        $v = $this->make(['avatar' => $file], ['avatar' => 'file|image|mimes:png,jpg|uploaded']);

        $this->assertTrue($v->passes());

        $bad = $this->make(['doc' => new UploadedFile('/tmp/x', 'script.exe', 'application/octet-stream', 100, UPLOAD_ERR_OK)], ['doc' => 'mimes:pdf,txt']);
        $this->assertTrue($bad->fails());
        unlink($path);

        // A file that cannot be read fails validation instead of crashing.
        $gone = $this->make(['avatar' => $file], ['avatar' => 'image']);
        $this->assertTrue($gone->fails());
    }

    public function test_message_bag_helpers(): void
    {
        $bag = new MessageBag(['email' => ['Invalid email', 'Required']]);
        $bag->add('email', 'Required');
        $bag->add('name', 'Missing name');

        $this->assertTrue($bag->has('email'));
        $this->assertFalse($bag->has('missing'));
        $this->assertSame(['Invalid email', 'Required'], $bag->get('email'));
        $this->assertSame('Invalid email', $bag->first('email'));
        $this->assertSame('Invalid email', $bag->first());
        $this->assertSame(['email', 'name'], $bag->keys());
        $this->assertTrue($bag->any());
        $this->assertSame(['email' => ['Invalid email', 'Required'], 'name' => ['Missing name']], $bag->toArray());
    }

    public function test_stop_on_first_failure(): void
    {
        $v = $this->make(['name' => ''], ['name' => 'required|min:3']);
        $v->stopOnFirstFailure();

        $this->assertTrue($v->fails());
        $this->assertCount(1, $v->errors()->get('name'));
    }

    public function test_unknown_rule_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->make(['x' => 'y'], ['x' => 'nonsense_rule'])->fails();
    }
}
