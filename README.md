# Moviezzz

A movie review site for CSC 235 (Team N). Users can browse, filter and sort movies, write reviews, like or dislike other people's reviews, save favorites, suggest missing movies, discuss movies in the forums, and report posts. Admins can moderate reviews and forum posts, manage users, and add or edit movies.

## Setup (Mac + XAMPP)

1. Put the project in XAMPP's `htdocs` folder (usually `/Applications/XAMPP/xamppfiles/htdocs/`) in a folder named exactly `moviezzz`. If you clone from GitHub, name the folder in the command:
   `git clone https://github.com/nerdyCaesar/CSC-235--MOVIEZZZZ.git moviezzz`
2. Start Apache and MySQL in XAMPP Manager, then open `http://localhost/phpmyadmin/`.
3. Click **Databases**. Create **moviezzz** with collation **utf8mb4_unicode_ci**, then select it in the left sidebar.
4. Open **Import** and run `sql/moviezzz.sql`. This one file creates every table and adds the sample movies.
5. Copy `app/config.example.php` to `app/config.local.php` and set your MySQL host, port, database name, username and password. A default XAMPP install usually uses `root` with a blank password.
6. Open **http://localhost/moviezzz/public/** in your browser. Use the URL; double-clicking a PHP file won't run it.
7. Register an account. **The first account registered on the site automatically becomes the admin** and sees **Admin Dashboard** in the menu. Every account after that is a regular member.
