<?php declare(strict_types=1);

namespace App\Repositories;

use App\Config\DatabaseConfig;
use App\Models\CmsFooterColumn;
use App\Models\CmsFooterLink;
use App\Models\CmsNavigationItem;
use App\Models\CmsNavigationMenu;
use InvalidArgumentException;
use PDO;
use Throwable;

final class CmsNavigationRepository
{
    public function __construct(
        private readonly DatabaseConfig $databaseConfig,
        private readonly ?PDO $pdo = null,
    ) {
    }

    private function connection(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        return ConnectionFactory::getConnection($this->databaseConfig);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function mapMenu(array $row): CmsNavigationMenu
    {
        return new CmsNavigationMenu(
            id: (int) $row['id'],
            name: (string) $row['name'],
            slug: (string) $row['slug'],
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function mapNavigationItem(array $row): CmsNavigationItem
    {
        return new CmsNavigationItem(
            id: (int) $row['id'],
            menuId: (int) $row['menu_id'],
            parentId: $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
            label: (string) $row['label'],
            url: (string) $row['url'],
            pageId: $row['page_id'] !== null ? (int) $row['page_id'] : null,
            displayOrder: (int) $row['display_order'],
            isActive: (bool) $row['is_active'],
            targetBlank: (bool) $row['target_blank'],
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function mapFooterColumn(array $row): CmsFooterColumn
    {
        return new CmsFooterColumn(
            id: (int) $row['id'],
            title: (string) $row['title'],
            displayOrder: (int) $row['display_order'],
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function mapFooterLink(array $row): CmsFooterLink
    {
        return new CmsFooterLink(
            id: (int) $row['id'],
            columnId: (int) $row['column_id'],
            label: (string) $row['label'],
            url: (string) $row['url'],
            displayOrder: (int) $row['display_order'],
        );
    }

    /**
     * @return list<CmsNavigationMenu>
     */
    public function listMenus(): array
    {
        $pdo = $this->connection();
        $stmt = $pdo->query('SELECT * FROM `cms_navigation_menus` ORDER BY `id` ASC');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $menus = [];
        foreach ($rows as $row) {
            $menus[] = $this->mapMenu($row);
        }

        return $menus;
    }

    public function findMenuById(int $id): ?CmsNavigationMenu
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT * FROM `cms_navigation_menus` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $this->mapMenu($row) : null;
    }

    public function findMenuBySlug(string $slug): ?CmsNavigationMenu
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT * FROM `cms_navigation_menus` WHERE `slug` = :slug LIMIT 1');
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $this->mapMenu($row) : null;
    }

    public function createMenu(string $name, string $slug): int
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('INSERT INTO `cms_navigation_menus` (`name`, `slug`) VALUES (:name, :slug)');
        $stmt->execute([
            ':name' => $name,
            ':slug' => $slug,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Distinguish missing records (`found: false`) from identical no-op saves (`changed: false`)
     * without relying on ambiguous MySQL `rowCount() === 0`.
     *
     * @return array{found: bool, changed: bool}
     */
    public function updateMenu(int $id, string $name, string $slug): array
    {
        $existing = $this->findMenuById($id);
        if ($existing === null) {
            return ['found' => false, 'changed' => false];
        }

        if ($existing->name === $name && $existing->slug === $slug) {
            return ['found' => true, 'changed' => false];
        }

        $pdo = $this->connection();
        $stmt = $pdo->prepare('UPDATE `cms_navigation_menus` SET `name` = :name, `slug` = :slug WHERE `id` = :id');
        $stmt->execute([
            ':name' => $name,
            ':slug' => $slug,
            ':id' => $id,
        ]);

        return ['found' => true, 'changed' => true];
    }

    /**
     * @return list<CmsFooterColumn>
     */
    public function listFooterColumns(): array
    {
        $pdo = $this->connection();
        $stmt = $pdo->query('SELECT * FROM `cms_footer_columns` ORDER BY `display_order` ASC');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $columns = [];
        foreach ($rows as $row) {
            $columns[] = $this->mapFooterColumn($row);
        }

        return $columns;
    }

    /**
     * @return list<CmsNavigationItem>
     */
    public function getNavigationItemsForMenu(int $menuId): array
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT * FROM `cms_navigation_items` WHERE `menu_id` = :menu_id ORDER BY `display_order` ASC, `id` ASC');
        $stmt->execute([':menu_id' => $menuId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->mapNavigationItem($row);
        }
        return $items;
    }

    public function findNavigationItemById(int $id): ?CmsNavigationItem
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT * FROM `cms_navigation_items` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $this->mapNavigationItem($row) : null;
    }

    public function pageExists(int $pageId): bool
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT 1 FROM `cms_pages` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $pageId]);

        return $stmt->fetchColumn() !== false;
    }

    public function countNavigationItemChildren(int $id): int
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM `cms_navigation_items` WHERE `parent_id` = :id');
        $stmt->execute([':id' => $id]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array{
     *   menu_id: int,
     *   parent_id: ?int,
     *   label: string,
     *   url: string,
     *   page_id: ?int,
     *   display_order: int,
     *   is_active: int,
     *   target_blank: int
     * } $data
     */
    public function createNavigationItem(array $data): int
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare(
            'INSERT INTO `cms_navigation_items` (`menu_id`, `parent_id`, `label`, `url`, `page_id`, `display_order`, `is_active`, `target_blank`)
             VALUES (:menu_id, :parent_id, :label, :url, :page_id, :display_order, :is_active, :target_blank)'
        );
        $stmt->execute([
            ':menu_id' => $data['menu_id'],
            ':parent_id' => $data['parent_id'],
            ':label' => $data['label'],
            ':url' => $data['url'],
            ':page_id' => $data['page_id'],
            ':display_order' => $data['display_order'],
            ':is_active' => $data['is_active'],
            ':target_blank' => $data['target_blank'],
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * @param array{
     *   parent_id: ?int,
     *   label: string,
     *   url: string,
     *   page_id: ?int,
     *   display_order: int,
     *   is_active: int,
     *   target_blank: int
     * } $data
     * @return array{found: bool, changed: bool}
     */
    public function updateNavigationItem(int $id, array $data): array
    {
        $existing = $this->findNavigationItemById($id);
        if ($existing === null) {
            return ['found' => false, 'changed' => false];
        }

        $isUnchanged = $existing->parentId === $data['parent_id']
            && $existing->label === $data['label']
            && $existing->url === $data['url']
            && $existing->pageId === $data['page_id']
            && $existing->displayOrder === $data['display_order']
            && ($existing->isActive ? 1 : 0) === $data['is_active']
            && ($existing->targetBlank ? 1 : 0) === $data['target_blank'];

        if ($isUnchanged) {
            return ['found' => true, 'changed' => false];
        }

        $pdo = $this->connection();
        $stmt = $pdo->prepare(
            'UPDATE `cms_navigation_items` SET
                `parent_id` = :parent_id,
                `label` = :label,
                `url` = :url,
                `page_id` = :page_id,
                `display_order` = :display_order,
                `is_active` = :is_active,
                `target_blank` = :target_blank
             WHERE `id` = :id'
        );
        $stmt->execute([
            ':parent_id' => $data['parent_id'],
            ':label' => $data['label'],
            ':url' => $data['url'],
            ':page_id' => $data['page_id'],
            ':display_order' => $data['display_order'],
            ':is_active' => $data['is_active'],
            ':target_blank' => $data['target_blank'],
            ':id' => $id,
        ]);

        return ['found' => true, 'changed' => true];
    }

    public function deleteNavigationItem(int $id): bool
    {
        if ($this->findNavigationItemById($id) === null) {
            return false;
        }

        $pdo = $this->connection();
        $stmt = $pdo->prepare('DELETE FROM `cms_navigation_items` WHERE `id` = :id');
        $stmt->execute([':id' => $id]);

        return true;
    }

    /**
     * @param list<array{id: int, display_order: int}> $items
     */
    public function reorderNavigationItems(int $menuId, array $items): void
    {
        $pdo = $this->connection();
        $pdo->beginTransaction();

        try {
            $checkStmt = $pdo->prepare('SELECT `id` FROM `cms_navigation_items` WHERE `menu_id` = :menu_id');
            $checkStmt->execute([':menu_id' => $menuId]);
            $validIds = array_flip(array_map('intval', $checkStmt->fetchAll(PDO::FETCH_COLUMN)));

            $stmt = $pdo->prepare(
                'UPDATE `cms_navigation_items` SET `display_order` = :display_order WHERE `id` = :id AND `menu_id` = :menu_id'
            );

            foreach ($items as $item) {
                $itemId = $item['id'];
                if (!isset($validIds[$itemId])) {
                    throw new InvalidArgumentException("Navigation item ID {$itemId} does not belong to menu ID {$menuId}.");
                }

                $stmt->execute([
                    ':display_order' => $item['display_order'],
                    ':id' => $itemId,
                    ':menu_id' => $menuId,
                ]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function findFooterColumnById(int $id): ?CmsFooterColumn
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT * FROM `cms_footer_columns` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $this->mapFooterColumn($row) : null;
    }

    public function createFooterColumn(string $title, int $displayOrder, ?int $maxColumns = null): int
    {
        $pdo = $this->connection();
        if ($maxColumns === null) {
            $stmt = $pdo->prepare('INSERT INTO `cms_footer_columns` (`title`, `display_order`) VALUES (:title, :display_order)');
            $stmt->execute([
                ':title' => $title,
                ':display_order' => $displayOrder,
            ]);

            return (int) $pdo->lastInsertId();
        }

        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $countSql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? 'SELECT COUNT(*) FROM `cms_footer_columns` FOR UPDATE'
                : 'SELECT COUNT(*) FROM `cms_footer_columns`';
            $currentCount = (int) $pdo->query($countSql)->fetchColumn();
            if ($currentCount >= $maxColumns) {
                throw new InvalidArgumentException(
                    "Maximum of {$maxColumns} dynamic footer columns is supported by the approved 4-column footer layout."
                );
            }

            $stmt = $pdo->prepare('INSERT INTO `cms_footer_columns` (`title`, `display_order`) VALUES (:title, :display_order)');
            $stmt->execute([
                ':title' => $title,
                ':display_order' => $displayOrder,
            ]);
            $columnId = (int) $pdo->lastInsertId();

            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->commit();
            }

            return $columnId;
        } catch (Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{found: bool, changed: bool}
     */
    public function updateFooterColumn(int $id, string $title, int $displayOrder): array
    {
        $existing = $this->findFooterColumnById($id);
        if ($existing === null) {
            return ['found' => false, 'changed' => false];
        }

        if ($existing->title === $title && $existing->displayOrder === $displayOrder) {
            return ['found' => true, 'changed' => false];
        }

        $pdo = $this->connection();
        $stmt = $pdo->prepare('UPDATE `cms_footer_columns` SET `title` = :title, `display_order` = :display_order WHERE `id` = :id');
        $stmt->execute([
            ':title' => $title,
            ':display_order' => $displayOrder,
            ':id' => $id,
        ]);

        return ['found' => true, 'changed' => true];
    }

    public function countFooterLinksInColumn(int $columnId): int
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM `cms_footer_links` WHERE `column_id` = :id');
        $stmt->execute([':id' => $columnId]);

        return (int) $stmt->fetchColumn();
    }

    public function deleteFooterColumn(int $id): bool
    {
        if ($this->findFooterColumnById($id) === null) {
            return false;
        }

        $pdo = $this->connection();
        $stmt = $pdo->prepare('DELETE FROM `cms_footer_columns` WHERE `id` = :id');
        $stmt->execute([':id' => $id]);

        return true;
    }

    public function findFooterLinkById(int $id): ?CmsFooterLink
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT * FROM `cms_footer_links` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $this->mapFooterLink($row) : null;
    }

    public function createFooterLink(int $columnId, string $label, string $url, int $displayOrder): int
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare(
            'INSERT INTO `cms_footer_links` (`column_id`, `label`, `url`, `display_order`)
             VALUES (:column_id, :label, :url, :display_order)'
        );
        $stmt->execute([
            ':column_id' => $columnId,
            ':label' => $label,
            ':url' => $url,
            ':display_order' => $displayOrder,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * @return array{found: bool, changed: bool}
     */
    public function updateFooterLink(int $id, string $label, string $url, int $displayOrder): array
    {
        $existing = $this->findFooterLinkById($id);
        if ($existing === null) {
            return ['found' => false, 'changed' => false];
        }

        if ($existing->label === $label && $existing->url === $url && $existing->displayOrder === $displayOrder) {
            return ['found' => true, 'changed' => false];
        }

        $pdo = $this->connection();
        $stmt = $pdo->prepare(
            'UPDATE `cms_footer_links` SET
                `label` = :label,
                `url` = :url,
                `display_order` = :display_order
             WHERE `id` = :id'
        );
        $stmt->execute([
            ':label' => $label,
            ':url' => $url,
            ':display_order' => $displayOrder,
            ':id' => $id,
        ]);

        return ['found' => true, 'changed' => true];
    }

    public function deleteFooterLink(int $id): bool
    {
        if ($this->findFooterLinkById($id) === null) {
            return false;
        }

        $pdo = $this->connection();
        $stmt = $pdo->prepare('DELETE FROM `cms_footer_links` WHERE `id` = :id');
        $stmt->execute([':id' => $id]);

        return true;
    }

    /**
     * @param list<array{id: int, display_order: int, links: list<array{id: int, display_order: int}>}> $columns
     */
    public function reorderFooter(array $columns): void
    {
        $pdo = $this->connection();
        $pdo->beginTransaction();

        try {
            $colCheckStmt = $pdo->query('SELECT `id` FROM `cms_footer_columns`');
            $validColIds = array_flip(array_map('intval', $colCheckStmt->fetchAll(PDO::FETCH_COLUMN)));

            $linkCheckStmt = $pdo->query('SELECT `id`, `column_id` FROM `cms_footer_links`');
            $linkColumnMap = [];
            foreach ($linkCheckStmt->fetchAll(PDO::FETCH_ASSOC) as $linkRow) {
                $linkColumnMap[(int) $linkRow['id']] = (int) $linkRow['column_id'];
            }

            $colStmt = $pdo->prepare('UPDATE `cms_footer_columns` SET `display_order` = :display_order WHERE `id` = :id');
            $linkStmt = $pdo->prepare(
                'UPDATE `cms_footer_links` SET `display_order` = :display_order WHERE `id` = :id AND `column_id` = :column_id'
            );

            foreach ($columns as $col) {
                $colId = $col['id'];
                if (!isset($validColIds[$colId])) {
                    throw new InvalidArgumentException("Footer column ID {$colId} does not exist.");
                }

                $colStmt->execute([':display_order' => $col['display_order'], ':id' => $colId]);

                foreach ($col['links'] as $link) {
                    $linkId = $link['id'];
                    if (!isset($linkColumnMap[$linkId]) || $linkColumnMap[$linkId] !== $colId) {
                        throw new InvalidArgumentException("Footer link ID {$linkId} does not belong to column ID {$colId}.");
                    }

                    $linkStmt->execute([
                        ':display_order' => $link['display_order'],
                        ':id' => $linkId,
                        ':column_id' => $colId,
                    ]);
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return list<array{column: CmsFooterColumn, links: list<CmsFooterLink>}>
     */
    public function getFooterStructure(): array
    {
        $pdo = $this->connection();
        $colsStmt = $pdo->query('SELECT * FROM `cms_footer_columns` ORDER BY `display_order` ASC, `id` ASC');
        $colRows = $colsStmt->fetchAll(PDO::FETCH_ASSOC);

        $structure = [];
        foreach ($colRows as $colRow) {
            $column = $this->mapFooterColumn($colRow);

            $linksStmt = $pdo->prepare('SELECT * FROM `cms_footer_links` WHERE `column_id` = :col_id ORDER BY `display_order` ASC, `id` ASC');
            $linksStmt->execute([':col_id' => $column->id]);
            $linkRows = $linksStmt->fetchAll(PDO::FETCH_ASSOC);

            $links = [];
            foreach ($linkRows as $linkRow) {
                $links[] = $this->mapFooterLink($linkRow);
            }

            $structure[] = [
                'column' => $column,
                'links' => $links,
            ];
        }

        return $structure;
    }
}
