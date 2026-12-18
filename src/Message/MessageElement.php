<?php

declare(strict_types=1);

namespace MiniPaviService\Message;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Text\Placeholders;
use MiniPaviService\Xml\XmlElements;
use MiniPaviService\Xml\XmlException;
use MiniPaviService\Xml\XmlLocation;

/**
 * A <message name="...">text</message> of an XML file: of a messages file
 * (MessagesXmlParser), or of a page redefining a message for itself (PageMessages)
 *
 * @internal
 */
final readonly class MessageElement
{
    private function __construct(
        public string $name,
        public string $text,
        private XmlLocation $location,
    ) {}

    /**
     * The message of a <message> element
     *
     * @param string $file name of the file, in errors
     *
     * @throws XmlException for one with an attribute but name (in a namespace, e.g. xsi:,
     *                      it isn't refused), without name, or whose text has a {{...}} that
     *                      isn't a placeholder (Placeholders::check()): found when the file is
     *                      read, not when the message is shown
     */
    public static function of(\SimpleXMLElement $element, string $file): self
    {
        $name = trim((string) $element['name']);
        $message = new self($name, trim((string) $element), XmlLocation::of($element, $file));
        try {
            XmlElements::refuseOtherAttributes(XmlElements::attributes($element), 'name');
            if ($name === '') {
                throw new InvalidValueException('name is missing');
            }
            Placeholders::check($message->text);
        } catch (InvalidValueException $e) {
            throw $message->error($e->getMessage());
        }

        return $message;
    }

    /**
     * An error of this element, giving where it is ("file line n: <message>: ...")
     */
    public function error(string $message): XmlException
    {
        return new XmlException($this->location->errorMessage('message', $message));
    }
}
