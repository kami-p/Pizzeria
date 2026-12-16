# Pizza Oujda 🍕

A web application for running a pizzeria: customers order online, delivery drivers manage their deliveries and an administrator oversees the business.

Final-year project (2025-2026), Web Design and Digital Marketing, Computer Engineering Department, École Supérieure de Technologie d'Oujda. The interface is in French.

## Features

**Visitors** can browse the pizzas, drinks and prices without an account.

**Customers** can
- sign up, log in and edit their profile
- add items to a cart and place an order
- choose cash, card or PayPal (card and PayPal are simulated, no money is taken)
- follow, cancel or reorder orders
- rate and review products

**Delivery drivers** can
- see available orders and take them
- mark deliveries as completed
- view their delivery history and manage their profile

**Administrators** can
- view orders, revenue and customer statistics
- manage orders, customers, the menu and drivers
- moderate reviews

## Built with

- HTML, CSS and JavaScript (AJAX with `fetch`)
- PHP with PDO
- MySQL
- XAMPP for local development, InfinityFree for hosting

## Project structure

```
index.php   Home page, menu, login and checkout
admin/      Administration panel
client/     Authentication, cart and customer profile
livreur/    Delivery driver area
includes/   Shared header and footer
css/  js/   Styles and scripts
```

## Running locally

1. Install [XAMPP](https://www.apachefriends.org/) and start Apache and MySQL.
2. Copy the project into the `htdocs` folder.
3. Create the database. The SQL file is not included in this repository.
4. Create `db_config.php` in the project root, defining a PDO connection named `$pdo`:

```php
<?php
$pdo = new PDO('mysql:host=localhost;dbname=pizzeria_db;charset=utf8mb4', 'root', '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
```

5. Open the project folder in your browser through `http://localhost/`.

