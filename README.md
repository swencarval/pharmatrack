# PharmaTrack

## Order setup

Import the customer, medicine, pharmacy, and pharmacy-inventory schemas before
importing `orders.sql`. The order tables use InnoDB so inventory deduction and
order header/item creation commit together.

Start Apache and MySQL in XAMPP, then open the site through
`http://localhost/pharmatrack/public/`. Customers place orders from the cart;
their orders are stored in `orders` and `order_items`, and appear in the admin
Orders view. Admins and pharmacists can update the order status there.

The database connection uses the `PHARMATRACK_DB_HOST`, `PHARMATRACK_DB_NAME`,
`PHARMATRACK_DB_USER`, and `PHARMATRACK_DB_PASSWORD` environment variables
when configured; otherwise it connects to the local `pharmatrack` database as
the XAMPP `root` user with an empty password.

## Chatbot setup

Import `chatbot_faqs.sql` into the `pharmatrack` database. The chat widget sends
messages to `api/chatbot.php`. Factual replies and suggested medicine names are
read from the database tables (`medicines`, `pharmacy_medicines`, `pharmacies`,
`chatbot_faqs`, `cart`, `wishlist_items`, `orders`, `order_items`, and
`support_tickets`); the chatbot does not use sample medicine data. Personal
cart, wishlist, order, and support information is returned only to the
authenticated customer who owns it. Admin credentials and other customers'
private records are never returned by the chatbot.

## Admin setup

Import `admins.sql` into the `pharmatrack` database to create the admin table
and its initial account. The admin dashboard remains available if pharmacy
password viewing is not configured; viewing saved pharmacy passwords requires
a 64-character hexadecimal `PHARMATRACK_CREDENTIAL_KEY` shared with the
instance that encrypted them.