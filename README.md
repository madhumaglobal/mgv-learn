# MGV Learn

MGV Learn is a free, self-hosted learning platform for creators, educators, coaching institutes, and organizations. You run it on your own website, publish courses, and let students preview lessons, enroll, and continue where they left off.

The current release is **1.1.1**. It is built with PHP 8.2 and [CodeIgniter 4](https://codeigniter.com/).

## What you can do

- Publish a public site with a homepage, course catalog, about page, contact page, testimonials, and a blog.
- Build courses from sections and lessons. A lesson can be text, video, or a PDF, and any lesson can be a free preview.
- Let students create an account, enroll, mark lessons complete, and resume the last lesson.
- Sell courses with Razorpay, or send students to an external payment link. Free courses can be joined without payment.
- Enroll a student by hand, and suspend or revoke access.
- Manage orders, payments, contact enquiries, navigation, email, and site branding from the admin panel.
- See when a newer release is available, then install it from the admin panel. A backup is saved first and restored if the update does not finish.

## Requirements

- PHP **8.2.0** or newer
- MySQL 8 or MariaDB, with an **empty database** created before setup
- Apache with `mod_rewrite` enabled
- These PHP extensions: `intl`, `mbstring`, `mysqli`, `json`, `curl`, `openssl`, `gd`, `fileinfo`, `zip`
- Write permission for the site folder and for `writable/`, `writable/cache/`, `writable/logs/`, `writable/session/`, and `writable/uploads/`

The database user needs permission to create tables in that empty database.

## Install

1. Download the release and upload it to your server.
2. Create an empty MySQL database and a database user that can access it.
3. Point the site at MGV Learn, using one of the layouts below.
4. Open the site in a browser. The setup screen appears when `.env` does not exist yet.
5. Enter the database details, the public site URL (including `https://`), and the administrator name, email, and password. The password needs at least 8 characters, with a letter and a number.
6. Submit the form. Setup creates the tables, writes `.env`, and signs the installation as complete.

When setup finishes, the page links to admin sign-in and shows a demo student login. Delete that demo student before you invite real learners. Sample courses are included so you can see the catalog and the lesson player.

Sign in to the admin panel at `/admin/login`. Students sign in at `/login`.

Setup will not run again after `.env` and `writable/installed.lock` exist. If setup fails halfway, empty the database, delete `.env` if it was created, and start again.

### Where to put the files

**Preferred.** Set the domain’s document root to the `public` folder. Application code, `.env`, and uploads stay outside the public web root.

**Shared hosting.** If the host can only use the account root, upload the whole project there. The `.htaccess` file in that folder serves the public site and blocks direct access to `app/`, `writable/`, `vendor/`, `.env`, and other private files. The host must allow `.htaccess` overrides.

Use the full public URL during setup, with a trailing slash, for example `https://courses.example.com/`.

## After installation

Work through these in the admin panel before you announce the site:

1. **Settings.** Set the site name, logo, favicon, brand colors, contact details, and footer.
2. **Email.** Add the outgoing mail settings. Password reset stays off until mail can be sent.
3. **Payments.** Add Razorpay test keys while you are checking out a purchase, then switch to live keys on the real site. You can also use an external payment link instead of, or as well as, Razorpay.
4. **Courses.** Replace the sample course, or create your own. Publish a course only when its lessons are ready. Mark a lesson as a free preview when visitors should open it before they enroll.
5. **Pages and navigation.** Edit the about and contact pages, then check the header links.
6. **Blog.** Write a post, add a featured image, and set the search title and description. Publish it when it should appear at `/blog`. Add Blog to the header from Navigation.

Keep `.env` private. It holds the database password and the application encryption key. Do not commit it, and do not replace it when you install an update.

## Update an existing site

Open **Updates** in the admin menu. When a newer release exists, a banner stays on every admin page until that release is installed. There is no close button.

Choose **Update now**. MGV Learn saves a backup of the site files and the database, installs the release, and applies the database updates. The existing `.env` file and `writable/uploads/` stay as they are. Logos, lesson files, and other uploads are in that folder. If the update does not finish, the previous release is restored from the backup.

The backup remains in `writable/backups/` after a successful update. That folder is not available on the public site.

Leave the page open until the update finishes. It can take a few minutes.

Do not open the setup screen again on a site that is already installed.

## Run it on your own computer

You need PHP 8.2, Composer, and MySQL.

```bash
composer install
cp env .env
php spark key:generate
```

Edit `.env` and set `app.baseURL`, the database name, and the database user. Create that empty database, then run:

```bash
php spark migrate --all
php spark db:seed DatabaseSeeder
php spark serve
```

Open the URL printed by `php spark serve`. For day-to-day local work, the browser setup above is enough and does not need these commands.

Run the test suite with:

```bash
composer test
```

## Project layout

| Path | Purpose |
| --- | --- |
| `app/` | Application code, views, and database migrations |
| `public/` | The public web root, including `index.php` |
| `install/` | The first-run setup screen |
| `writable/` | Cache, logs, sessions, and uploads. This directory must stay writable |
| `env` | A template for `.env`. The real `.env` is created by setup |

## License

MGV Learn is open source under the [Mozilla Public License 2.0](LICENSE).

Developed by [Madhuma Global](https://madhumaglobal.com).
