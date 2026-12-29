<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

use Yilmazmurad\Unsubkit\Exception\InvalidKeyException;

final readonly class KeyRing
{
    /** @var array<string, SigningKey> */
    private array $keysById;

    /**
     * @param list<SigningKey> $previousKeys
     */
    public function __construct(
        public SigningKey $current,
        array $previousKeys = [],
    ) {
        $keys = [$current->id => $current];
        foreach ($previousKeys as $key) {
            if (isset($keys[$key->id])) {
                throw InvalidKeyException::duplicateId($key->id);
            }
            $keys[$key->id] = $key;
        }

        $this->keysById = $keys;
    }

    public function find(string $id): ?SigningKey
    {
        return $this->keysById[$id] ?? null;
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->keysById);
    }
}
