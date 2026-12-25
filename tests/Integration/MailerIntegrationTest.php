<?php

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Mailer;

final class MailerIntegrationTest extends IntegrationTestCase
{
    private function configureMailpit(): void
    {
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_host','mailpit') ON DUPLICATE KEY UPDATE `value`='mailpit'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_port','1025') ON DUPLICATE KEY UPDATE `value`='1025'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_from_address','from@example.com') ON DUPLICATE KEY UPDATE `value`='from@example.com'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_from_name','Turtle Test') ON DUPLICATE KEY UPDATE `value`='Turtle Test'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_username','') ON DUPLICATE KEY UPDATE `value`=''");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_password','') ON DUPLICATE KEY UPDATE `value`=''");
    }

    public function testSendAndSendTemplateViaMailpit(): void
    {
        $this->configureMailpit();

        self::assertTrue(Mailer::send('to@example.com', 'Hello', '<p>Body</p>'));
        self::assertTrue(Mailer::sendTemplate(
            'to@example.com',
            'Template Subject',
            'Hi there',
            'This is the body',
            'https://example.com/action',
            'Click me'
        ));

        // invalid recipient/sender
        self::assertFalse(Mailer::send('not-an-email', 'x', 'y'));
    }

    public function testSendWithAttachments(): void
    {
        $this->configureMailpit();
        $tmp = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($tmp, "hello attachment");
        $tmp2 = tempnam(sys_get_temp_dir(), 'att2');
        file_put_contents($tmp2, "%PDF-1.4 fake");

        $ok = Mailer::sendTemplate(
            'to@example.com',
            'With attachment',
            'Hi',
            'Body',
            '',
            '',
            [
                ['path' => $tmp, 'name' => 'note.txt'],
                ['path' => $tmp2, 'name' => 'doc.pdf'],
                ['path' => '/no/such/file.txt', 'name' => 'missing.txt'], // skipped
            ]
        );
        self::assertTrue($ok);

        @unlink($tmp);
        @unlink($tmp2);
    }

    public function testSendFailureBadHost(): void
    {
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_host','127.0.0.1') ON DUPLICATE KEY UPDATE `value`='127.0.0.1'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_port','1') ON DUPLICATE KEY UPDATE `value`='1'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_from_address','from@example.com') ON DUPLICATE KEY UPDATE `value`='from@example.com'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_username','') ON DUPLICATE KEY UPDATE `value`=''");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_password','') ON DUPLICATE KEY UPDATE `value`=''");
        self::assertFalse(Mailer::send('to@example.com', 'x', 'y'));
    }
}
