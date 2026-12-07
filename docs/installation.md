# Install Helper on development

> If you want to configure the **Helper** platform on the development environment, please follow the steps below:

## Prerequisites

In addition of the main [prerequisites](/?id=prerequisites), you must have this tools installed on your development environment:

- Composer
- NPM

## Screenshots

<div>
    <img src="_media/1.png" width="20%"></img> 
    <img src="_media/2.png" width="20%"></img> 
    <img src="_media/3.png" width="20%"></img> 
    <img src="_media/4.png" width="20%"></img> 
    <img src="_media/5.png" width="20%"></img> 
    <img src="_media/6.png" width="20%"></img> 
    <img src="_media/7.png" width="20%"></img> 
    <img src="_media/8.png" width="20%"></img> 
    <img src="_media/9.png" width="20%"></img> 
    <img src="_media/10.png" width="20%"></img> 
    <img src="_media/11.png" width="20%"></img> 
    <img src="_media/12.png" width="20%"></img> 
    <img src="_media/13.png" width="20%"></img> 
    <img src="_media/14.png" width="20%"></img> 
    <img src="_media/15.png" width="20%"></img> 
    <img src="_media/16.png" width="20%"></img> 
    <img src="_media/17.png" width="20%"></img> 
    <img src="_media/18.png" width="20%"></img> 
    <img src="_media/19.png" width="20%"></img> 
    <img src="_media/20.png" width="20%"></img> 
    <img src="_media/21.png" width="20%"></img> 
    <img src="_media/22.png" width="20%"></img> 
    <img src="_media/23.png" width="20%"></img> 
    <img src="_media/24.png" width="20%"></img> 
    <img src="_media/25.png" width="20%"></img> 
    <img src="_media/26.png" width="20%"></img> 
</div>


## Installing the project

First thing to do is to clone the project by using the git command: 

```bash
git clone https://github.com/devaslanphp/project-management.git
```

## Dependencies

After you clone the project, you need to follow the below steps to install **back** and **front** dependencies:

1. Run the following command to install **back** dependencies:

```bash
composer install
```

2. Run the following command to install **front** dependencies:

```bash
npm install
```

## Configuration

The next step is to configure the platform **environment variables**.

Before you can do this, you need to copy `.env.example` file to `.env` file, then you must configure the following elements:

|Key|Description|
|---|---|
|**APP_URL**|This is the URL that will be used to access your platform|
|**DB_HOST**|The host ip address or hostname to access your MySQL database|
|**DB_PORT**|The port used to access your MySQL database|
|**DB_DATABASE**|The name of your MySQL database|
|**DB_USERNAME**|The username to authenticate to your MySQL database|
|**DB_PASSWORD**|The password to authenticate to your MySQL database|
|**MAIL_HOST**|The host ip address or hostname to access your SMTP server used for sending emails|
|**MAIL_PORT**|The port used by your SMTP server|
|**MAIL_USERNAME**|The username to authenticate to your SMTP server|
|**MAIL_PASSWORD**|The password to authenticate to your SMTP server|
|**MAIL_ENCRYPTION**|The encryption used by your SMTP server|
|**MAIL_FROM_ADDRESS**|The email address that will send the emails from the platform|
|**PUSHER_APP_ID**|The Pusher application ID|
|**PUSHER_APP_KEY**|The Pusher application KEY|
|**PUSHER_APP_SECRET**|The Pusher application Secret|
|**PUSHER_HOST**|The Pusher host used|
|**PUSHER_APP_CLUSTER**|The Pusher cluster used (by default `mt1`)|
|**GITHUB_ID**|Github application ID (needed for Github social login)|
|**GITHUB_SECRET**|Github application Secret (needed for Github social login)|
|**GOOGLE_CLIENT_ID**|Google client ID (needed for Google social login)|
|**GOOGLE_CLIENT_SECRET**|Google client Secret (needed for Google social login)|
|**FACEBOOK_CLIENT_ID**|Facebook client ID (needed for Facebook social login)|
|**FACEBOOK_CLIENT_SECRET**|Facebook client Secret (needed for Facebook social login)|
|**TWITTER_CLIENT_ID**|Twitter client ID (needed for Twitter social login)|
|**TWITTER_CLIENT_SECRET**|Twitter client Secret (needed for Twitter social login)|

The last step in the configuration of the platform, is the generation of the **application key**, to do this please execute the following command at the root level of the folder `helper/`:

```bash
php artisan key:generate
```

## Queue

The platform uses a Queue system for sending notifications and emails, so you need to run this command from the root of `helper/` folder:

```bash
php artisan queue:work
```

## Postmark API on Laravel Cloud

In the [Project Manager production environment](https://cloud.laravel.com/ganda-media/project-management/production), configure these environment variables and deploy a revision that includes the Postmark Composer dependencies:

| Variable | Value |
| --- | --- |
| `MAIL_MAILER` | `postmark` |
| `MAIL_FROM_ADDRESS` | `project-management@gandamediasolutions.com` |
| `MAIL_FROM_NAME` | `Project Manager` |
| `POSTMARK_API_KEY` | The Postmark **Server API token** for the transactional server, entered as a Cloud secret |
| `APP_URL` | The public HTTPS URL of the deployed app, not the Laravel Cloud dashboard URL |
| `QUEUE_CONNECTION` | `sync` for the first email smoke test; no worker is needed. To test queued delivery separately, use an asynchronous connection. For the database queue, set `database`, run migrations, and configure a Cloud worker for `default` (equivalent to `php artisan queue:work database --queue=default`). |

Charlie should confirm that the existing `POSTMARK_API_KEY` secret shown under `gandamediasolutions.com / production` is available to **Project Manager / production**. If it is not already shared there, Charlie must make it available in that environment directly in Cloud. Do not commit the value or paste it into a command or chat. A nonempty `POSTMARK_API_KEY` takes precedence; existing installs can continue using `POSTMARK_TOKEN` when `POSTMARK_API_KEY` is unset or empty. SMTP settings are not used by the Postmark API mailer.

Verify the sender address or its domain in Postmark before testing. For an asynchronous test, confirm that the worker is running the new release with the same mail configuration and consumes the app's default queue.

### Account activation smoke test

1. Once a live send is approved, sign in as the bootstrapped administrator and use **Users → New user** to invite a dedicated test inbox with a non-admin role. This form creates a `db` account and queues its activation notification after the account and role are saved. The backend has no public registration, social callback, or OIDC routes; form login is the only sign-in path for this rollout.
2. With `sync`, the notification runs after the create transaction commits, without a worker. Check Postmark Activity and the inbox for **Validate your account** from the configured sender. For an asynchronous test, check the worker and failed-jobs table separately.
3. Open **Verify my account** in a signed-out session. Check the link uses the public HTTPS app URL, set a password, then sign out and sign back in through `/login`. Confirm the original link cannot be reused. Remove the disposable user when done.

## Object Storage on Laravel Cloud

Attach the bucket to the Project Manager environment as disk `private`, mark it as the default, and redeploy with the locked `league/flysystem-aws-s3-v3` adapter. Laravel Cloud registers the named disk and sets `FILESYSTEM_DISK`; make sure no custom setting points the default at another disk. There is no need to define `private` in `config/filesystems.php` or copy bucket credentials into app configuration.

Keep Cloud object storage private and do not enable a public bucket domain. Upload a sample file using a ticket editor, confirm the media row stores `disk=private`, download as a project member, and check the same app link as a guest, a non-member, and after revoking membership. Also verify that the unsigned object URL cannot be opened and that the app link returns a download, not a redirect to S3. Check the upload CORS policy and lifecycle for Livewire's temporary objects. Inventory pre-existing ticket media and inline rich-editor uploads: files on other disks are not served by the new download endpoint. Migrate files to the private bucket and remove any public copies or links before sign-off; no automatic move occurs.

## Database

The last step before being able to serve the **Helper** platform is the installation and configuration of the database.

1. Create a database on the same server that you configured in environment variables.
2. Run database migrations by executing the command

```bash
php artisan migrate
```

3. On a fresh installation only, seed reference data and permissions. Seeding does not create or promote any user:

```bash
php artisan db:seed
```

### First administrator on Laravel Cloud

1. Back up an existing database. Deploy with `php artisan migrate --force` before serving requests with `SESSION_DRIVER=database`; the `sessions` table is separate from Breezy sessions. On a new database only, run `php artisan db:seed --force` for the reference data. Do not reseed a populated database.
2. Open an interactive shell for the deployed app and run `php artisan app:bootstrap-admin` **once**, outside automated deploy hooks. Enter a real name and a previously unused email, then enter and confirm a unique password of at least 8 characters and at most 72 bytes at the hidden prompts. Do not put the password in command arguments, Cloud logs, or chat. The account is already verified; no email is sent. The command creates a `Bootstrap administrator` role as its one-time marker; keep it in place and use the Users UI for subsequent accounts.
3. Sign in at `/login`, then reload the dashboard to confirm the database-backed session survives another request. On an upgraded database, check for the old demo account `john.doe@helper.app`; disable it and revoke its sessions and tokens before exposing the app. Removing seed credentials does not remove accounts from an existing database. Do not import the legacy SQL dump on Cloud.

> Last thing before you can server the project you need to use the following command to generate vite assets:
> 
> - Generate assets for production: `npm run build`
> - Generate assets for development: `npm run dev` or `vite`

And voilà! You can now serve the platform as a **Laravel** application by running this command `php artisan serve` or use your favorite **WEB** server to serve it.

Last thing to do, run the below command to clear all caches:

```bash
php artisan optimize:clear
```

Enjoy *coding* into the **Helper** platform :nerd_face:
