<?php

declare(strict_types=1);

namespace Exora\Auth;

use Closure;

/**
 * Authorization gates and policies.
 *
 * Gate::define('edit-post', fn (User $user, Post $post) => ...)
 * Gate::policy(Post::class, PostPolicy::class)
 * Gate::allows('edit-post', $post)
 */
class Gate
{
    /** @var array<string, Closure> */
    protected array $abilities = [];

    /** @var array<class-string, class-string> */
    protected array $policies = [];

    /** Asked about an ability that no policy and no define() knows. */
    protected ?Closure $fallback = null;

    protected ?Authenticatable $user = null;

    /** Set by forUser(), also for a guest (null). */
    protected bool $userGiven = false;

    protected Closure $userResolver;

    /**
     * @param (callable(): ?Authenticatable)|null $userResolver
     */
    public function __construct(?callable $userResolver = null)
    {
        $this->userResolver = $userResolver !== null
            ? Closure::fromCallable($userResolver)
            : static fn (): ?Authenticatable => null;
    }

    /**
     * @param Closure $callback fn(?Authenticatable $user, mixed ...$arguments): mixed
     */
    public function define(string $ability, Closure $callback): void
    {
        $this->abilities[$ability] = $callback;
    }

    /**
     * @param class-string $model
     * @param class-string $policy
     */
    public function policy(string $model, string $policy): void
    {
        $this->policies[$model] = $policy;
    }

    /**
     * @param Closure $callback fn(?Authenticatable $user, string $ability): bool
     */
    public function fallback(Closure $callback): void
    {
        $this->fallback = $callback;
    }

    public function forUser(?Authenticatable $user): static
    {
        $gate = clone $this;
        $gate->user = $user;
        $gate->userGiven = true;

        return $gate;
    }

    public function has(string $ability): bool
    {
        return isset($this->abilities[$ability]);
    }

    /**
     * @param mixed $arguments model instance or class name for policy resolution
     */
    public function allows(string $ability, mixed ...$arguments): bool
    {
        return $this->check($ability, array_values($arguments)) === true;
    }

    /**
     * @param mixed $arguments
     */
    public function denies(string $ability, mixed ...$arguments): bool
    {
        return !$this->allows($ability, ...$arguments);
    }

    /**
     * @param mixed $arguments
     */
    public function authorize(string $ability, mixed ...$arguments): void
    {
        if ($this->denies($ability, ...$arguments)) {
            throw new AuthorizationException("This action is unauthorized: [{$ability}].");
        }
    }

    /**
     * @param list<mixed> $arguments
     */
    public function check(string $ability, array $arguments = []): bool
    {
        $user = $this->userGiven ? $this->user : ($this->userResolver)();

        // Policy-based check: ability like "update" on a model instance or class name.
        $policyResult = $this->callPolicy($ability, $user, $arguments);

        if ($policyResult !== null) {
            return $policyResult === true;
        }

        if (isset($this->abilities[$ability])) {
            return ($this->abilities[$ability])($user, ...$arguments) === true;
        }

        return $this->fallback !== null && ($this->fallback)($user, $ability) === true;
    }

    /**
     * The registered policy, or App\Policies\PostPolicy for App\Models\Post.
     */
    protected function policyFor(string $model): ?string
    {
        if (isset($this->policies[$model])) {
            return $this->policies[$model];
        }

        if (!str_contains($model, '\\Models\\')) {
            return null;
        }

        $policy = str_replace('\\Models\\', '\\Policies\\', $model) . 'Policy';

        return class_exists($policy) ? $policy : null;
    }

    /**
     * @param list<mixed> $arguments
     */
    protected function callPolicy(string $ability, ?Authenticatable $user, array $arguments): ?bool
    {
        $model = $arguments[0] ?? null;
        $policyClass = null;

        if (is_object($model)) {
            $policyClass = $this->policyFor($model::class);
        } elseif (is_string($model) && class_exists($model)) {
            $policyClass = $this->policyFor($model);
        } elseif ($model === null && count($this->policies) === 1 && !isset($this->abilities[$ability])) {
            // Ability without explicit model: try every registered policy.
            foreach ($this->policies as $candidate) {
                $policy = new $candidate();

                if (method_exists($policy, $ability)) {
                    return $this->invokePolicy($policy, $ability, $user, $arguments) === true;
                }
            }

            return null;
        }

        if ($policyClass === null || !class_exists($policyClass)) {
            return null;
        }

        $policy = new $policyClass();

        if (!method_exists($policy, $ability)) {
            return null;
        }

        return $this->invokePolicy($policy, $ability, $user, $arguments) === true;
    }

    /**
     * @param list<mixed> $arguments
     */
    protected function invokePolicy(object $policy, string $ability, ?Authenticatable $user, array $arguments): mixed
    {
        // Policy methods receive (user, model...) — without the model class name if it is the first arg as string.
        $args = $arguments;

        if ($args !== [] && is_string($args[0]) && class_exists($args[0])) {
            array_shift($args);
        }

        // A method that does not accept null refuses guests.
        $type = ((new \ReflectionMethod($policy, $ability))->getParameters()[0] ?? null)?->getType();

        if ($user === null && $type !== null && !$type->allowsNull()) {
            return false;
        }

        $result = $policy->{$ability}($user, ...$args);

        if ($result === null && $user === null) {
            return false;
        }

        return $result;
    }
}
