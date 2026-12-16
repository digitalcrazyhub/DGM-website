<?php declare(strict_types=1);

namespace App\Services;

use App\Repositories\CmsNavigationRepository;
use InvalidArgumentException;

final class CmsNavigationFooterService
{
    public function __construct(
        private readonly CmsNavigationRepository $navigationRepository,
    ) {
    }

    /**
     * @param list<\App\Models\CmsNavigationItem> $items
     * @throws InvalidArgumentException
     */
    public function validateNoCircularNesting(int $itemId, ?int $parentId, array $items): void
    {
        if ($parentId === null) {
            return;
        }
        if ($itemId === $parentId) {
            throw new InvalidArgumentException("Navigation item cannot be its own parent.");
        }

        $itemMap = [];
        foreach ($items as $item) {
            if ($item->id !== null) {
                $itemMap[$item->id] = $item;
            }
        }

        $currentParentId = $parentId;
        $depth = 0;
        while ($currentParentId !== null) {
            if ($currentParentId === $itemId) {
                throw new InvalidArgumentException("Circular nesting detected in navigation hierarchy.");
            }
            if (!isset($itemMap[$currentParentId])) {
                break;
            }
            $currentParentId = $itemMap[$currentParentId]->parentId;
            $depth++;
            if ($depth > 10) {
                throw new InvalidArgumentException("Navigation nesting depth exceeded.");
            }
        }
    }
}
