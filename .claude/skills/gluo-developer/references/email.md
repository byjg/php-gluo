# Email: byjg/mailwrapper

Email sending is abstracted behind `MailWrapperInterface`. The active provider is selected
by a connection URI in the environment config — no code changes when switching providers.
The test environment uses `FakeSenderWrapper` automatically: it sends nothing and keeps every
envelope, so a test can check what would have been sent.

---

## Sending an email

Retrieve the mailer and a pre-built envelope from the DI container, then send:

```php
use ByJG\Mail\Wrapper\MailWrapperInterface;

$mailer   = Config::get(MailWrapperInterface::class);
$envelope = Config::get('MAIL_ENVELOPE', [
    'user@example.com',            // To address
    'Welcome to the platform',     // Subject
    'welcome',                     // Template file (templates/emails/welcome.html)
    ['name' => 'Jane', 'link' => 'https://example.com/activate/xxx'],
]);

$result = $mailer->send($envelope);
```

`MAIL_ENVELOPE` is a factory registered in `config/dev/06-external.php`. It:
1. Loads and renders the Jinja2 template from `templates/emails/`
2. Wraps it in an `Envelope` with the `EMAIL_TRANSACTIONAL_FROM` address
3. Adds an environment prefix to the subject when not in prod (e.g. `[dev] Welcome…`)

---

## Building an Envelope manually

Use this when you don't need a template or need full control:

```php
use ByJG\Mail\Envelope;

$envelope = new Envelope();
$envelope->setFrom('noreply@example.com', 'My App');
$envelope->addTo('user@example.com', 'Jane Doe');
$envelope->addCC('manager@example.com');
$envelope->addBCC('audit@example.com');
$envelope->setSubject('Your order has shipped');
$envelope->setBody('<h1>It\'s on its way!</h1>');   // HTML

$result = $mailer->send($envelope);
// $result->success  bool
// $result->id       string|null — provider message ID
```

### Attachments and embedded images

```php
// Attached file (shows as download)
$envelope->addAttachment('invoice.pdf', '/tmp/invoice-42.pdf', 'application/pdf');

// Embedded image (inline in HTML body)
$envelope->addEmbedImage('logo', '/var/www/assets/logo.png', 'image/png');
$envelope->setBody('<img src="cid:logo"> <p>Thanks for your order.</p>');
```

---

## Email templates

Templates live in `templates/emails/` and use **Jinja2 syntax**:

```html
<!-- templates/emails/welcome.html -->
<h1>Hi {{ name }},</h1>
<p>Click <a href="{{ link }}">here</a> to activate your account.</p>
```

Add new templates by creating a `.html` file in that directory. The loader adds the
`.html` extension when it is missing — pass `'welcome'` as the template name.

---

## Providers and connection URIs

Set `EMAIL_CONNECTION` in `config/{env}/credentials.env`:

| Provider | URI format |
|---|---|
| SMTP (plain) | `smtp://localhost:25` |
| SMTP + STARTTLS | `tls://user:pass@smtp.host.com:587` |
| SMTP + SSL | `ssl://user:pass@smtp.host.com:465` |
| Mailgun API | `mailgun://API_KEY@yourdomain.com` |
| Mailgun EU | `mailgun://API_KEY@yourdomain.com?region=eu` |
| Amazon SES | `ses://ACCESS_KEY:SECRET_KEY@us-east-1` |
| PHP mail() | `sendmail://localhost` |
| **Testing** | `fakesender://nothing` |

```ini
# config/dev/credentials.env
EMAIL_CONNECTION=tls://you@gmail.com:app-password@smtp.gmail.com:587
EMAIL_TRANSACTIONAL_FROM="My App <noreply@example.com>"

# config/test/credentials.env
EMAIL_CONNECTION=fakesender://nothing
```

---

## DI registration pattern

Providers are registered in `config/{env}/06-external.php`. The test environment
is already wired to `FakeSenderWrapper` — no extra setup needed for tests.

```php
// config/dev/06-external.php
use ByJG\Config\Config;
use ByJG\Mail\MailerFactory;
use ByJG\Mail\Wrapper\FakeSenderWrapper;
use ByJG\Mail\Wrapper\MailgunApiWrapper;
use ByJG\Mail\Wrapper\MailWrapperInterface;
use ByJG\Mail\Wrapper\PHPMailerWrapper;

return [
    MailWrapperInterface::class => function () {
        MailerFactory::registerMailer(MailgunApiWrapper::class);
        MailerFactory::registerMailer(FakeSenderWrapper::class);
        MailerFactory::registerMailer(PHPMailerWrapper::class);

        return MailerFactory::create(Config::get('EMAIL_CONNECTION'));
    },
];
```

`MailerFactory::create($connectionString)` picks the wrapper by the URI scheme among the
**registered** ones; a scheme with no registered wrapper throws
`ProtocolNotRegisteredException`. The starter registers `MailgunApiWrapper` (`mailgun://`),
`FakeSenderWrapper` (`fakesender://`) and `PHPMailerWrapper` (`smtp://`, `tls://`, `ssl://`: the
scheme the dev, staging and prod `credentials.env` ship with). For `ses://` add
`MailerFactory::registerMailer(AmazonSesWrapper::class);`, for `sendmail://` `SendMailWrapper`
(both in `ByJG\Mail\Wrapper`).

---

## Testing emails

In the test environment `EMAIL_CONNECTION=fakesender://nothing` means `send()` never touches a
mail server. Like the other wrappers, `FakeSenderWrapper` validates the envelope first: no recipient
or no sender throws `InvalidEMailException`. A valid envelope is kept and `send()` succeeds.

```php
use ByJG\Mail\Wrapper\FakeSenderWrapper;

class WelcomeTest extends BaseApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FakeSenderWrapper::clear();
    }

    public function testWelcomeEmailIsSent(): void
    {
        // Trigger the endpoint that sends a welcome email
        $body = $this->sendRequest(
            (new FakeApiRequester())
                ->withMethod('POST')->withPath('/register')
                ->withRequestBody(json_encode(['email' => 'jane@example.com']))
                ->expectStatus(200)
        );

        // FakeSenderWrapper keeps every envelope it was given
        $sent = FakeSenderWrapper::getSent();
        $this->assertCount(1, $sent);
        $this->assertEquals(['jane@example.com'], $sent[0]->getTo());
        $this->assertStringContainsString('Welcome', $sent[0]->getBody());
    }
}
```

The envelopes are kept in a static list for the whole PHP process, so clear it before each
test: `FakeSenderWrapper::clear()` in `setUp()`. `getSent()` returns the `Envelope` objects in
the order they were sent.

---

## Quick reference

| Goal | Code |
|---|---|
| Send with template | `Config::get('MAIL_ENVELOPE', [$to, $subject, 'tpl', $vars])` then `$mailer->send($envelope)` |
| Send plain HTML | `new Envelope($from, $to, $subject, $html)` then `$mailer->send()` |
| Add CC / BCC | `$envelope->addCC($email)` / `$envelope->addBCC($email)` |
| Attach a file | `$envelope->addAttachment($name, $path, $mime)` |
| Embed an image | `$envelope->addEmbedImage($cid, $path, $mime)` — reference as `cid:$cid` in body |
| Switch provider | Change `EMAIL_CONNECTION` URI in `credentials.env` |
| Disable in tests | `EMAIL_CONNECTION=fakesender://nothing` (already set in test config) |
| Check sent mail in tests | `FakeSenderWrapper::getSent()` (clear with `FakeSenderWrapper::clear()`) |