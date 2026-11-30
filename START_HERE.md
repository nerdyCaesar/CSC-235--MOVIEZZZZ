# Moviezzz: database and PHP starter

## Start here on your Mac

1. Extract this ZIP. Keep the folder name `moviezzz`.
2. Start Apache and MySQL in XAMPP Manager, following your professor's instructions. Open `http://localhost/phpmyadmin/` (or use the phpMyAdmin link in the XAMPP dashboard).
3. Click **Databases**. Create **moviezzz** with collation **utf8mb4_unicode_ci**. Select it in the left sidebar.
4. Open **Import**, choose `sql/01_schema.sql`, and run it. Alternatively paste that file into the SQL tab. Run this only on a new, empty database.
5. Import `sql/02_seed.sql` next.
6. Place the entire `moviezzz` folder in your XAMPP `htdocs` directory. A common Mac location is `/Applications/XAMPP/xamppfiles/htdocs/`; confirm the location for your installation.
7. Copy `app/config.example.php` to `app/config.local.php`. Set your MySQL host, port, database name, username and password. The example's root/blank-password values are placeholders for a local XAMPP installation, not credentials verified on your Mac.
8. Open **http://localhost/moviezzz/public/**. If your Apache uses another port, include it in the URL. You must use the URL, not double-click a PHP file.
9. Register an account, open a movie, submit a rating, edit it, and favorite the movie.
10. In phpMyAdmin, inspect `contacts`, `users`, `credentials`, `reviews`, and `favorites` to see what your actions saved.
