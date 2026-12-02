# PharmaTrack

## Database setup

Create a MySQL/MariaDB database named `pharmatrack`, select it in phpMyAdmin,
and import [`pharmatrack (1).sql`](./pharmatrack%20(1).sql). This is the
complete schema and sample-data dump; it creates the tables used by customer
accounts, medicines, pharmacies, inventory, carts, orders, support, the
chatbot, and the admin dashboard. Import it once into a new/empty database.
Do not import it over a database containing data you need to keep.

Start Apache and MySQL in XAMPP, then open the site through
`http://localhost/pharmatrack/`. Customers place orders from the cart;
their orders are stored in `orders` and `order_items`, and appear in the admin
Orders view. Admins and pharmacists can update the order status there.

For an existing database that does not yet have the encrypted-password
column, back up the database and run `users_password_encryption.sql` once.
The full dump already includes this column.

The database connection uses the `PHARMATRACK_DB_HOST`, `PHARMATRACK_DB_NAME`,
`PHARMATRACK_DB_USER`, and `PHARMATRACK_DB_PASSWORD` environment variables
when configured; otherwise it connects to the local `pharmatrack` database as
the XAMPP `root` user with an empty password.

## Chatbot setup

The database dump includes the `chatbot_faqs` table and initial FAQ records, so
no separate chatbot SQL import is needed. The chat widget sends messages to
`api/chatbot.php`. Factual replies and suggested medicine names are read from
the database tables (`medicines`, `pharmacy_medicines`, `pharmacies`,
`chatbot_faqs`, `cart`, `wishlist_items`, `orders`, `order_items`, and
`support_tickets`); the chatbot does not use sample medicine data. Personal
cart, wishlist, order, and support information is returned only to the
authenticated customer who owns it. Admin credentials and other customers'
private records are never returned by the chatbot.

## Admin setup

The database dump includes the `admins` table and its initial account; no
separate admin SQL import is needed. The dashboard remains available when
password viewing is not configured. Viewing saved passwords requires PHP
OpenSSL and a 64-character hexadecimal `PHARMATRACK_CREDENTIAL_KEY` shared
with the instance that encrypted them. Keep this key outside the web root and
back it up securely; without the original key, encrypted passwords cannot be
recovered. Customer passwords are still hashed for authentication and are
additionally encrypted for future registrations when the key is configured.
Passwords already stored only as hashes cannot be decoded, but are captured
into encrypted storage after each customer's next successful sign-in.
