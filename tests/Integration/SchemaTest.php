<?php
declare(strict_types=1);

namespace Tests\Integration;

use PDOException;

/**
 * Vérifie que la structure de la base protège l'intégrité des données
 * (contraintes CHECK, unicité, clés étrangères) et que le jeu de démo est cohérent.
 */
final class SchemaTest extends DatabaseTestCase
{
    public function testSeedCreatesExpectedReferenceData(): void
    {
        $this->assertSame(['user', 'employee', 'admin'], $this->column('SELECT code FROM roles ORDER BY id'));
        $this->assertSame(7, $this->countRows('menus'));
        $this->assertSame(14, $this->countRows('allergens'));
        $this->assertSame(7, $this->countRows('opening_hours'));
    }

    public function testExactlyOneAdministratorExists(): void
    {
        $admins = $this->column("SELECT u.email FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'admin'");
        $this->assertCount(1, $admins);
    }

    public function testEveryMenuOffersAStarterAMainAndADessert(): void
    {
        $incomplete = $this->column(
            "SELECT m.slug FROM menus m
             JOIN menu_dishes md ON md.menu_id = m.id
             JOIN dishes d ON d.id = md.dish_id
             GROUP BY m.id
             HAVING COUNT(DISTINCT d.course) < 3"
        );
        $this->assertSame([], $incomplete);
    }

    public function testSeedOrderPricesFollowBusinessRules(): void
    {
        // Prix/personne = base/min ; -10 % dès min+5 ; livraison 5 € + 0,59 €/km hors Bordeaux
        $inconsistent = $this->column(
            "SELECT o.order_number FROM orders o JOIN menus m ON m.id = o.menu_id
             WHERE o.menu_price <> ROUND(m.base_price / m.min_people * o.people_count, 2)
                OR o.discount_amount <> IF(o.people_count >= m.min_people + 5, ROUND(o.menu_price * 0.10, 2), 0)
                OR o.delivery_fee <> IF(o.delivery_city = 'Bordeaux', 0, ROUND(5 + 0.59 * o.distance_km, 2))
                OR o.total_price <> o.menu_price - o.discount_amount + o.delivery_fee"
        );
        $this->assertSame([], $inconsistent);
    }

    public function testEmailMustBeUnique(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo->exec(
            "INSERT INTO users (role_id, first_name, last_name, email, phone, address, postal_code, city, password_hash)
             VALUES (1, 'Copie', 'Doublon', 'marie.dupont@exemple.test', '0600000000', 'rue', '33000', 'Bordeaux', 'x')"
        );
    }

    public function testReviewRatingMustBeBetweenOneAndFive(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo->exec("INSERT INTO reviews (order_id, user_id, rating, comment) VALUES (5, 4, 6, 'Trop bien')");
    }

    public function testOnlyOneReviewPerOrder(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo->exec("INSERT INTO reviews (order_id, user_id, rating, comment) VALUES (1, 4, 3, 'Second avis')");
    }

    public function testMenuPriceCannotBeNegative(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo->exec('UPDATE menus SET base_price = -1 WHERE id = 1');
    }

    public function testOpeningHoursMustCloseAfterOpening(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo->exec("UPDATE opening_hours SET opens_at = '18:00', closes_at = '09:00' WHERE day_of_week = 1");
    }

    public function testCannotDeleteAMenuThatHasOrders(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo->exec('DELETE FROM menus WHERE id = 1');
    }

    public function testDeletingAMenuRemovesItsImagesAndComposition(): void
    {
        $this->pdo->exec(
            "INSERT INTO menus (id, theme_id, diet_id, slug, title, description, min_people, base_price, conditions)
             VALUES (99, 1, 1, 'menu-test', 'Menu test', 'Description', 4, 100, 'Aucune')"
        );
        $this->pdo->exec("INSERT INTO menu_images (menu_id, url, alt) VALUES (99, 'https://exemple.test/a.jpg', 'Image')");
        $this->pdo->exec('INSERT INTO menu_dishes (menu_id, dish_id) VALUES (99, 1)');

        $this->pdo->exec('DELETE FROM menus WHERE id = 99');

        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM menu_images WHERE menu_id = 99')->fetchColumn());
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM menu_dishes WHERE menu_id = 99')->fetchColumn());
        // Le plat partagé n'est pas supprimé
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM dishes WHERE id = 1')->fetchColumn());
    }

    /** @return list<mixed> */
    private function column(string $sql): array
    {
        return $this->pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN);
    }

    private function countRows(string $table): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    }
}
