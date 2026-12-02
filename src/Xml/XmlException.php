<?php

declare(strict_types=1);

namespace MiniPaviService\Xml;

use MiniPaviService\MiniPaviServiceException;

/**
 * An XML file that can't be read as expected, the message giving the file and line (XmlDocument).
 * The framework's parsers rethrow it as their own exception (PageXmlException,
 * MessagesException); a service reading its own files may do the same.
 */
final class XmlException extends \RuntimeException implements MiniPaviServiceException {}
