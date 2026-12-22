<?php
/*
 * Copyright (C) 2026 Xibo Signage Ltd
 *
 * Xibo - Digital Signage - https://xibosignage.com
 *
 * This file is part of Xibo.
 *
 * Xibo is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 *
 * Xibo is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with Xibo.  If not, see <http://www.gnu.org/licenses/>.
 */
namespace Xibo\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Ratchet\ConnectionInterface;
use Xibo\Controller\Server;
use Xibo\Entity\Queue;

class ServerTest extends TestCase
{
    private Queue $queue;
    private Server $server;

    protected function setUp(): void
    {
        $this->queue = new Queue();
        $this->queue->addKey('http://cms', 'valid-key');
        $this->server = new Server($this->queue, new NullLogger());
    }

    public function testValidInitLinksDisplay(): void
    {
        $conn = $this->connect();

        $this->server->onMessage($conn, json_encode(['type' => 'init', 'key' => 'valid-key', 'channel' => 'chan']));

        $this->assertFalse($conn->closed);
        $this->assertNotNull($this->server->getDisplayById('chan'));
    }

    /**
     * Malformed init messages must close the offending socket without throwing.
     *  an uncaught error here would take down the whole XMR process.
     */
    #[DataProvider('rejectedInitProvider')]
    public function testRejectedInitClosesConnection(string $message): void
    {
        $conn = $this->connect();

        $this->server->onMessage($conn, $message);

        $this->assertTrue($conn->closed);
        $this->assertNull($this->server->getDisplayById('chan'));
    }

    public static function rejectedInitProvider(): array
    {
        return [
            'missing key' => ['{"type":"init","channel":"chan"}'],
            'empty key' => ['{"type":"init","key":"","channel":"chan"}'],
            // Sent by players which parse an empty <xmrCmsKey type="string"/> node into an object
            'object key' => ['{"type":"init","key":{"type":"string"},"channel":"chan"}'],
            'list key' => ['{"type":"init","key":["valid-key"],"channel":"chan"}'],
            'numeric key' => ['{"type":"init","key":123,"channel":"chan"}'],
            'boolean key' => ['{"type":"init","key":true,"channel":"chan"}'],
            'unknown key' => ['{"type":"init","key":"nope","channel":"chan"}'],
            'missing channel' => ['{"type":"init","key":"valid-key"}'],
            'object channel' => ['{"type":"init","key":"valid-key","channel":{"type":"string"}}'],
            'numeric channel' => ['{"type":"init","key":"valid-key","channel":123}'],
            'object type' => ['{"type":{"a":"b"},"key":"valid-key","channel":"chan"}'],
            'wrong type' => ['{"type":"other","key":"valid-key","channel":"chan"}'],
        ];
    }

    /**
     * Messages which are not a JSON object must close the socket, and must not throw.
     */
    #[DataProvider('nonObjectMessageProvider')]
    public function testNonObjectMessageClosesConnection(string $message): void
    {
        $conn = $this->connect();

        $this->server->onMessage($conn, $message);

        $this->assertTrue($conn->closed);
        $this->assertNull($this->server->getDisplayById('chan'));
    }

    public static function nonObjectMessageProvider(): array
    {
        return [
            'not json' => ['not json'],
            'json string' => ['"init"'],
            'json number' => ['42'],
            'json boolean' => ['true'],
        ];
    }

    /**
     * Open a fake connection against the server
     */
    private function connect(): ConnectionInterface
    {
        $conn = new class implements ConnectionInterface {
            public int $resourceId = 1;
            public bool $closed = false;
            public array $sent = [];

            public function send($data)
            {
                $this->sent[] = $data;
                return $this;
            }

            public function close()
            {
                $this->closed = true;
            }
        };

        $this->server->onOpen($conn);
        return $conn;
    }
}
