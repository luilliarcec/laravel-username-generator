<?php

namespace Luilliarcec\LaravelUsernameGenerator\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Luilliarcec\LaravelUsernameGenerator\Contracts\DriverContract;
use Luilliarcec\LaravelUsernameGenerator\Drivers\Name;
use Luilliarcec\LaravelUsernameGenerator\Exceptions\UsernameGeneratorException;

/**
 * @mixin Model
 */
trait HasUsername
{
    /**
     * Maximum number of similar usernames that are read to get the last suffix.
     */
    private const SIMILAR_USERNAMES_LIMIT = 1000;

    /**
     * Maximum number of suffixes that are checked in each exact lookup query.
     */
    private const USERNAME_LOOKUPS_PER_QUERY = 256;

    /**
     * The column where the username will be stored.
     */
    abstract protected function getUsernameColumn(): string;

    /**
     * The name/email or value with which the username will be generated.
     */
    abstract protected function getName(): string;

    /**
     * Boot the has username trait for a model.
     */
    public static function bootHasUsername(): void
    {
        static::creating(function (self $model) {
            $model->setAttribute($model->getUsernameColumn(), $model->getUsername());
        });
    }

    /**
     * Driver to use to generate the username.
     */
    protected function getUsernameDriver(): DriverContract
    {
        return new Name;
    }

    /**
     * If the "Name" driver is used and the record stores the last name,
     * separately, the value can be returned here.
     */
    protected function getLastName(): ?string
    {
        return null;
    }

    /**
     * Generate the username for this model.
     *
     * @throws UsernameGeneratorException
     */
    public function getUsername(): string
    {
        $driver = $this->getUsernameDriver();

        $username = $driver->make($this->getName(), $this->getLastName());
        $username = $this->transformUsername($username);

        return $this->setSuffixUsername($username);
    }

    /**
     * Apply transformation code to the username, by default it is transformed
     * to lower case.
     */
    protected function transformUsername(string $username): string
    {
        return mb_strtolower($username, 'UTF-8');
    }

    /**
     * If the username is duplicate, a numeric suffix is set.
     *
     * The suffix is the highest one in use plus one. When there are too many
     * similar usernames to read them all, the next free suffix is searched.
     *
     * @throws UsernameGeneratorException
     */
    protected function setSuffixUsername(string $username): string
    {
        $usernames = $this->getDuplicateOrSimilarUsernames($username);

        if ($usernames->count() >= self::SIMILAR_USERNAMES_LIMIT) {
            return $username.$this->findFreeUsernameSuffix($username);
        }

        $last = $this->getUsernameSuffixes($username, $usernames)->max();

        if ($last === null) {
            return $username;
        }

        // PHP clamps longer numbers to PHP_INT_MAX, so there is no next one.
        if ($last === PHP_INT_MAX) {
            return $username.$this->findFreeUsernameSuffix($username);
        }

        return $username.($last + 1);
    }

    /**
     * Configure the query and use soft delete, if present.
     */
    protected function getUsernameQuery(): Builder
    {
        if (in_array(SoftDeletes::class, class_uses_recursive($this))) {
            return $this->query()->withTrashed();
        }

        return $this->query();
    }

    /**
     * Search similar or repeated username, up to SIMILAR_USERNAMES_LIMIT.
     *
     * It uses an equality and a range instead of LIKE or regular expressions,
     * because every engine resolves them with a regular index on the column
     * (PostgreSQL and SQLite do not use it for LIKE). In both binary and
     * linguistic collations, digits are sorted between "0" and "A".
     */
    protected function getDuplicateOrSimilarUsernames(string $username): Collection
    {
        $column = $this->getUsernameColumn();

        $suffixed = $this->getUsernameQuery()
            ->select($column)
            ->where($column, '>=', "{$username}0")
            ->where($column, '<', "{$username}A")
            ->orderBy($column)
            ->limit(self::SIMILAR_USERNAMES_LIMIT);

        return $this->getUsernameQuery()
            ->select($column)
            ->where($column, $username)
            ->toBase()
            ->unionAll($suffixed->toBase())
            ->pluck($column);
    }

    /**
     * Get the numeric suffixes of the usernames, being 0 the username without
     * a suffix. Those that continue with something else are not duplicates.
     *
     * @return Collection<int, int>
     */
    protected function getUsernameSuffixes(string $username, Collection $usernames): Collection
    {
        $length = mb_strlen($username, 'UTF-8');

        return $usernames
            ->map(fn ($value) => mb_substr((string) $value, $length, null, 'UTF-8'))
            ->filter(fn (string $suffix) => $suffix === '' || ctype_digit($suffix))
            ->map(fn (string $suffix) => (int) $suffix)
            ->values();
    }

    /**
     * Find a free suffix with a few exact lookups, no matter how many similar
     * usernames there are. If the suffixes in use have no gaps, it is the
     * highest one plus one.
     *
     * It first tries the powers of two and then narrows the search between the
     * last suffix in use and the first free one until they are consecutive.
     *
     * @throws UsernameGeneratorException
     */
    protected function findFreeUsernameSuffix(string $username): int
    {
        $column = $this->getUsernameColumn();
        $candidates = array_map(fn (int $exponent) => 2 ** $exponent, range(0, 62));
        $used = 0;
        $free = null;

        do {
            $usernames = $this->getUsernameQuery()
                ->whereIn($column, array_map(fn (int $suffix) => $username.$suffix, $candidates))
                ->toBase()
                ->pluck($column);

            $suffixes = $this->getUsernameSuffixes($username, $usernames)->flip();

            foreach ($candidates as $candidate) {
                if (! $suffixes->has($candidate)) {
                    $free = $candidate;

                    break;
                }

                $used = $candidate;
            }

            if ($free === null) {
                throw new UsernameGeneratorException("There is no free suffix for the username [{$username}].");
            }

            $step = intdiv($free - $used - 1, self::USERNAME_LOOKUPS_PER_QUERY) + 1;
            $candidates = $free - $used > 1 ? range($used + $step, $free - 1, $step) : [];
        } while ($candidates !== []);

        return $free;
    }
}
