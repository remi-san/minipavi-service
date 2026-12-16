:robot: I have created a release *beep* *boop*
---


## [0.2.0](https://github.com/remi-san/minipavi-service/compare/v0.1.0...v0.2.0) (2026-12-16)


### † BREAKING CHANGES

* **vdt:** Screen::of(), and so the web view and ServiceTester's screen, scroll content in roll mode instead of wrapping the cursor to row 1; ScreenListener has a scrolled() method.
* **client:** HtmlForm's constructor takes a PageSeal (wrapping the PageSigner) instead of a PageSigner.
* **client:** HtmlForm's constructor takes a PageSigner after its renderer; the page posts back its input and the lines kept signed (a page rendered by an earlier version is refused), and the lines kept under `lines` instead of `content[]`.
* **http:** ServiceClient's constructor takes a ClientWiring instead of a Client (wrap a client in a GivenClient), and ServiceClient::handlersFor() and HandlerWiring::handler() take the service's ContextSigner.
* **minitel:** InputField, and so <input validwith>, refuses Correction and Annulation, and Suite and Retour for a message (several lines), which it accepted.
* **http:** HtmlForm::read() and HtmlClient::exchange() throw RefusedPageException instead of InvalidValueException for a page they refuse; a refused context is logged as "Request refused".
* **client:** ClearScreens::fromLast() is removed (use Compactor::compact()), and HtmlForm's last constructor parameter is a Compactor instead of a ClearScreens.
* **http:** HeaderSender declares status(int $code) and outputStartedAt(): ?string; a HeaderSender of a service implements them.
* **testing:** KernelBuilder::wiredService() is removed (use buildService()). ServiceTester::for() throws a LogicException when the builder has neither withContextKey() nor withUnsignedContext(), instead of not signing the context.
* **http:** KernelBuilder::withLogger() adds a logger: a second call no longer replaces the first logger, both receive everything. CombinedLogger is built with CombinedLogger::none() and with(), instead of its constructor over two loggers.
* **page:** Key's and TextStyle's bg is a ?BackgroundColor, not a ?Color (new BackgroundColor($color)).
* **page:** XmlTag::check() takes a \Closure: a callable of another kind (a string, an array) is wrapped with Closure::fromCallable() or the first-class callable syntax ($f(...)).
* **page:** TagPosition::inLoop() is renamed enteringLoop() (a TagParser of a service's own reads the children of a loop with it).
* **vdt:** Videotex's INVERSE_ON, INVERSE_OFF, UNDERLINE_ON, UNDERLINE_OFF, BLINK_ON, BLINK_OFF, MASK_ON, MASK_OFF, SIZE_NORMAL, SIZE_DOUBLE_HEIGHT, SIZE_DOUBLE_WIDTH and SIZE_DOUBLE are removed: use the attributes of Vdt\Screen\Attribute, with Vdt::attributes() (e.g.
* **vdt:** Vdt::textColor(), Vdt::backgroundColor(), Videotex::textColor() and Videotex::backgroundColor() are removed: use Vdt::attributes(new TextColor($color)) or Vdt::attributes(new BackgroundColor($color)), or the attribute's code() for its bytes.
* **page:** EndKey's constructor takes ?int $row instead of ?Position $position: pass the row (new EndKey($label, $shift, 22, $color)) instead of new Position(22).
* **client:** InputDisplay throws InvalidValueException for a spaceChar that isn't one character from space to ~ (U+0020 to U+007E): '' (the gateway's default, a space for a field, a dot for a form), several characters, accented or control characters. Write ' ' for blank cells. HtmlField refuses the same, and draws spaceChar whole.
* **page:** a page without the scroll attribute leaves the Minitel in page mode.
* **vdt:** Vdt\Writing\Writer is internal.
* **page:** a page without the scroll attribute (Setup's scroll null) leaves the Minitel in page mode, rather than as it was; every page sends page mode before its clear screen; Setup::toVdt() is replaced by Setup::around(), which takes the drawing.
* **vdt:** new Offset($x, $y) throws an InvalidValueException for an x outside -40..40 or a y outside -24..24, which it used to accept (moving the whole content off the screen).
* **page:** Display\Text throws an InvalidValueException for a text past the last column or of a size discarded on its row; pages with such a <text> are refused.
* **page:** AttributeValues::without() is removed, and Placement::placeByRow() gives an element inside a <foreach>, when the page is read, row 24 instead of no row.
* **page:** a page with a {{...}} that isn't a placeholder, in any text or attribute, is refused.
* **controller:** Command::contextSent() takes a SessionContexts rather than the serialized context, and CallMode::contextSent() likewise; a call as a new connection (RunCommand::connectTo(), CallMode::Connect) sends a new session's context rather than an empty one.
* **testing:** a ServiceTester action during which the service fails throws its exception, instead of showing the error message: a test of that error calls expectError() before the action.
* **http:** KernelBuilder::wiredService() requires a second argument, the LoggerInterface the Service logs to besides the builder's logger.
* **page:** an <input> without lines is now a one-line text field, no longer a message of 2 lines. A page relying on the default says lines="2".
* **page:** a page with two <endkey>, or two elements of a service's OncePerPage rule, is refused. ParsedNodes::node() is replaced by ParsedNodes::element() for a display element and heldBy() for an element holding others.
* **gateway:** GatewayResponse refuses a context of 64,001 to 65,000 characters (InvalidValueException); the gateway already cut it, so the next request failed.
* **vdt:** HtmlField::blankUnder() is removed, for
* **client:** PostedForm no longer has $content: the lines posted are the page's, HtmlPageState::$lines (its fourth value).
* **client:** HtmlForm::render() and renderLeaving() take an HtmlPageState and the service's URL instead of the screen, the context and the input. HtmlPageState::after() takes the input of the page.
* **client:** HtmlField's $masked (bool) is replaced by $mask (?Mask), with isMasked(), and a fourth value, $spaceChar. The input posted back by the web view's page has "mask" and "spaceChar" instead of "masked". PostedValues::isTrue() is removed.
* **client:** PostedForm no longer has a context: it is in its page (PostedForm::$page->context, HtmlPageState's third value).
* **client:** ClientExchange::respond() takes the service as a Gateway\Responder: respond(GatewayResponse $response, Responder $service). A client of a service implements it so.
* **context:** HmacContextSigner takes the clock first: new HmacContextSigner(ClockInterface $clock, string $key, int $lifetime = HmacContextSigner::LIFETIME). The signed format changes: contexts signed before the update don't verify, so sessions in progress get the error response once, and the next key runs the default route.
* **http:** KernelBuilder::build() throws a \LogicException unless the service gives its URL (withServiceUrl()) or says it is taken from the request (withServiceUrlFromRequest()). withRequestUrl(RequestUrl) is removed: use withServiceUrl(getenv('SERVICE_URL') ?: ''), or  withServiceUrlFromRequest(getenv('TRUSTED_PROXIES') ?: '').
* **http:** RequestUrl is built from an Origin: new RequestUrl(new ServiceUrl($url)) or new RequestUrl(new RequestOrigin($trustedProxies)), instead of new RequestUrl(?string $serviceUrl, string $trustedProxies).
* **controller:** RunCommand::connectTo() no longer takes $state and $parameters; it always gives a RunCommand<never>.
* **gateway:** a call to another service (CallMode::Connect) sends an empty context to the gateway, no longer this service's context.
* **http:** KernelBuilder::wiredService()'s parameter is renamed from $signer to $fallbackSigner: a call passing it by name (signer: ...) must use fallbackSigner: instead.
* **controller:** a PaginatedList whose pageData() gives page, pageCount, itemCount, perPage, firstItem or lastItem now makes
* **client:** the HTML view is at /web, next to the service's script, not at ?web=true, which now goes to the emulator like any other browser's request; ServiceClient::web() matches it with AtHtmlPath(HtmlPath::Page). The web server must send /web to public/index.php.
* **http:** RequestUrl::script(), the service URL and the gateway's next URL, no longer ends with the path after the script (PATH_INFO) when the server gives one (e.g. php -S): it is the script's URL.
* **client:** HtmlRenderer takes no font (its constructor has no parameter) and style() takes the font's URL; HtmlRenderer::MINITEL_FONT is now HtmlFont::MINITEL_FONT; HtmlForm::render() and renderLeaving() take the service's URL (serviceUrl:, the page's title and the base of its font's URL) instead of title:; ServiceClient::web() and ServiceWiring::webClient() take an HtmlFont instead of a file name; ServiceClient::handlerFor() is now handlersFor(), returning the client's resources and its handler; the HTML page needs the web server to send fonts/Minitel.ttf, next to the script, to it.
* **page:** Key and EndKey labels, and centred or filled Text, count the cells the Minitel shows (Vdt::textLength()): a label with characters sent as several (& ¨ ﬂ ∆) that fitted its row may now be refused with an InvalidValueException, and such a Text is centred and filled by its wider width.
* **vdt:** Vdt::text() and Vdt::line0() send ´ ª     & ¨ as ASCII (", -, ..., EUR) and any other character the Minitel doesn't have, or byte that isn't UTF-8, as one ?, where they sent its UTF-8 bytes (split by spaces for some): the bytes sent for them change, and & and ¨ take three cells instead of one.
* **page:** a <key> whose label goes past column 40, and an <endkey> whose labels (endkey.shift and endkey) are longer than 38 characters together, are refused (Key and EndKey throw InvalidValueException). Key::badge() takes a Position instead of a column.
* **page:** Page\Display\Size is removed; TextStyle::$size is a ?Vdt\Screen\Attribute\CharacterSize.
* **minitel:** FormField::overlaps() is removed; use $field->span->overlaps($other->span).
* **router:** RouterBuilder::addRoute() throws a LogicException for a route name already added, instead of replacing that route.
* **http:** the logger of Service, ServiceRunner, Dispatcher and EmulatorRedirect is a LoggerInterface, no longer nullable: omit it rather than passing null.
* **vdt:** Vdt\Screen\Cursor::position(int, int) is renamed moveTo(int, int); position() now returns the cursor's Minitel\Position, replacing row() and col(); Cursor::at() takes a Position instead of a row and a column.
* **page:** XmlTag::$at (a string) is now XmlTag::$location, an XmlLocation; the constructors of ElementNode, ForeachNode and IfNode take the XmlLocation of their element instead of a string.
* **page:** ElementBuilder::checkPlacement() is removed: an element that can't be everywhere gives a PlacementRule (e.g. new OncePerPage('tag')) from its set's placementRules(), which every PageElements now implements (return [] for none). ElementFactory's constructor takes the arrays of builders and of placement rules.
* **client:** HtmlClient takes only its HtmlForm, and HtmlExchange no longer takes the messages: the HtmlForm's give the error leaving the service.
* **page:** Text takes a TextStyle ($style: color, bg, size) instead of $color, $bg and $size: new Text($text, $position, $centered, new TextStyle($color, $bg, $size), $fill).
* **page:** ForeachNode takes a ForeachLoop (items, as, row, step), its children and its location, instead of six values; ForeachLoop moves from Page\Parser\Tag to Page\Template, without its node() method.
* **minitel:** InputField and InputForm take an InputDisplay ($display) instead of $cursor and $spaceChar, read as $field->display->cursor and $field->display->spaceChar.
* **cli:** VdtOffsetCommand::execute() no longer throws Symfony's InvalidArgumentException for an x or y that isn't an integer: it writes the message to the standard error and returns Command::FAILURE (exit 1), without the console's error box and usage line.
* **vdt:** Zone::delimiterAttributesFrom() is removed, with no public replacement (the diff is the Writer's, in the internal Writing\DelimiterAttributes); Zone::settings() lists the zone attributes setting a zone.
* **vdt:** Attributes::changesFrom() is removed: use (new Writing\AttributeChanges($current, $target))->attributes();
* **minitel:** InputField::isValidatedWith() is removed: read
* **page:** <form> is a tag of the page XML format: a service's display element of that tag is refused when the PageXmlParser is built.
* **page:** XmlTag's constructor takes the file's name instead of the location, and XmlTag::of() is removed (new XmlTag() takes the same arguments).
* **command:** CommandSender and MiniPaviGateway have a new method, readForm(), which their implementations must add.
* **html:** InputCommandJson is replaced by HtmlInputJson, which HtmlForm takes instead; HtmlForm::render() takes ?HtmlInput instead of ?InputCommand, and HtmlPageState's $command is $input, an ?HtmlInput.
* **page:** Page::inputCommand() takes ?InputValues instead of an array of lines and returns ?ReadingCommand; Page gains inputValues(); RunCommand::readInput() takes ?ReadingCommand; InputCommand's $prefill is InputValues (InputValues::lines()) instead of a list of strings; MinitelPage's $input is a ?ReadingCommand instead of an ?InputField.
* **page:** PageXmlParser's second parameter is all the display elements, no longer those added to the framework's: a service giving its own passes new ElementSets(new StandardElements(), $itsOwn). ElementFactory::of() takes one PageElements, and NoElements is removed (new ElementSets() has no elements).
* **vdt:** Offset::apply() writes the text character it moves to column 1 as a delimiter of its zone, losing the character, where the zone's background colour or masking would otherwise be lost.
* see the previous commits: KernelBuilder::build() needs withContextKey() or withUnsignedContext(), and ServiceTester is built with ServiceTester::for($kernelBuilder).
* **testing:** ServiceTester's constructor is private: build it with ServiceTester::for(KernelBuilder::for($router, $messages)), optionally with a Terminal, instead of new ServiceTester($service, $serializer).
* **http:** KernelBuilder::build() throws a \LogicException without withContextKey() (or with an empty key) nor withUnsignedContext(); a service that ran unsigned calls withUnsignedContext(). The warning's message is now "The context is not signed: it can be forged".
* **controller:** PaginatedList no longer has itemsPerPage() and onOtherKey(). PaginatedController's constructor is now ($page, $list, $otherKeys, $itemsPerPage, $opening = OpeningPage::Given): onOtherKey() moves to an OtherKeys (respond(), or StayOnPage), and itemsPerPage() to the controller's $itemsPerPage.
* **client:** MiniPaviGateway::send() is replaced by waitForKey(), readInput() and callService(): a gateway of a service's own implements these three methods instead.
* **vdt:** Attributes::charset() returns a Vdt\Screen\Attribute\Charset instead of a string, and Attributes::withCharset() takes one instead of the byte SI or SO (Attributes is reachable from the public Screen, through
* **message:** Messages::get() (and so Page::message()) throws a MessagesException, a \RuntimeException, instead of a \LogicException, for a message without text, or a placeholder without variable or whose value isn't text.
* HtmlRenderer::style() for a missing font and ContextSerializer::serialize() for parameters that can't be JSON throw an InvalidValueException (an \InvalidArgumentException), no longer a \RuntimeException; Paginator, HmacContextSigner and RequestUrl throw an InvalidValueException instead of a bare \InvalidArgumentException.
* **client:** Vdt\Screen\HtmlRenderer is now Client\Html\HtmlRenderer (HtmlRenderer::MINITEL_FONT included).
* **controller:** Response is an interface: a response extending it directly implements it instead (`implements Response`, with `@implements Response<TState>`).
* **controller:** Paginator::itemCount(), index() and limit() are removed: read $paginator->itemCount, $paginator->index and $paginator->perPage.
* **minitel:** Terminal::remoteAddr() is removed: read $terminal->remoteAddr.
* **controller:** Request::state(), parameters(), key(), content() and terminal() are removed: read $request->state, $request->parameters, $request->key, $request->content and $request->terminal.
* **controller:** ShownPage::$paginator is private: use $page->parameters() for the PageParameters keeping the page.
* **message:** Messages::check() throws a MessagesException for two messages of different enums with the same name, which used to share their text silently: give one of them another name.
* **message:** a text with a {{...}} that isn't a placeholder (e.g. {{1}}) now throws a MessagesException naming the message when the Messages is built (constructor, with()), instead of a LogicException from Messages::get() when it is shown.
* **text:** Placeholders::malformed() is private: call Placeholders::check(), which throws an InvalidValueException naming the first {{...}} that isn't a placeholder.
* **vdt:** MiniPaviService\Vdt\Parser, Player, Pen, ScreenListener, StandInSpace and ClearedSpaces are now in MiniPaviService\Vdt\Playing, MiniPaviService\Vdt\Token in MiniPaviService\Vdt\Playing\Token, and MiniPaviService\Vdt\Writer and OffsetWriter in MiniPaviService\Vdt\Writing.
* **core:** MiniPaviService\Core\Route, RouteContext, Router, RouterBuilder and UnknownRouteException are now in MiniPaviService\Core\Routing; MiniPaviService\Core\Context, KeptRoute and ContextSerializer in MiniPaviService\Core\Context (e.g. MiniPaviService\Core\Context\Context); MiniPaviService\Core\Signing in MiniPaviService\Core\Context\Signing.
* **gateway:** MiniPaviService\Gateway\Command, CommandSender, InputCommand, ServiceCallCommand, WaitForKeyCommand and CallMode are now in MiniPaviService\Gateway\Command (e.g. MiniPaviService\Gateway\Command\InputCommand).
* **client:** the classes of MiniPaviService\Client are now in MiniPaviService\Client\Html (HtmlClient, HtmlCommandRenderer, HtmlExchange, HtmlForm, HtmlPageState, InputCommandJson, PostedForm) and MiniPaviService\Client\MiniPavi (MiniPaviClient, MiniPaviCliGateway, MiniPaviCommandWriter, MiniPaviExchange, MiniPaviGateway).
* **client:** MiniPaviService\Gateway\Client and MiniPaviService\Gateway\ClientExchange are now MiniPaviService\Client\Client and MiniPaviService\Client\ClientExchange.
* **vdt:** Cell::text(), and so Screen::line(), text() and preview(), ServiceTester and `minipavi preview`, read SUB as "à" in text, no longer "?".
* **vdt:** Cell::text(), Screen::line(), text() and preview() (and so ServiceTester's screen) give ë for 0x5E,   for 0x60 (a middle <line>), è for 0x7B, ï for 0x7D, î for 0x7E (a bottom <line>) and à for 0x7F, instead of ^, `, {, }, ~ and the DEL byte.
* **vdt:** Screen discards ESC N on row 0, so line(0) of content writing double width there shows each character once (e.g. AB, not AABB), in one column.
* **vdt:** Screen shows CAN in double height, double width and double size as a Minitel does: the row above cleared too, the spaces running on over the next row in double width.
* **vdt:** Screen has a tall character in the row above too: line() and text() show it on both rows (as a wide one shows in both of its columns), and cell() gives its top half there. HtmlRenderer draws one span per cell, a sized character inside it as <span class="g">, with the classes w2, h2, right and bottom.
* **vdt:** Cell's constructor takes the Part it shows, after the attributes, and Cell has a public `part` property.
* **vdt:** Screen::of(), the HTML preview and Offset give a different screen for content moving the cursor on row 0 with VT, BS, LF or HT: VT is ignored there, BS stays on row 0, and LF (or HT from column 40) goes back to the position the cursor had before the positioning onto row 0. Cursor::left(), right(), down() and up() change accordingly.
* **page:** Key::badge() takes the column the badge starts in, as a third parameter.
* **vdt:** Screen (cells, line(), text(), preview(), the HTML preview) and Testing\ServiceTester give the cells after a tall delimiter (double height or double size) on the row above it its zone, as a Minitel does; and a tall text character's top half is text on the row above, carrying that row's zone on over the empty or mosaic cell it covers, and ending the zone of a delimiter it covers.
* **html:** in HtmlRenderer's markup, a blinking cell in inverse video has the class blink-inverse instead of blink.
* **page:** a page's <text bg="..."> now sends a space with the background colour before the text, which overwrites the cell before it (two in double width) or, at the start of the row, moves the text one character right; without fill="yes", a space on black after it, which overwrites the cell after it. Its whole text now shows on bg. A filled text ending in the last column no longer clears the next row.
* **vdt:** Screen (line(), text(), preview(), the HTML preview) and Testing\ServiceTester now show a G2 character a Minitel doesn't have as _ (·, Ì, Û, ˙, Ï, Ú, ‰, ˆ, ¸, ˇ, ˝ and their capitals, Œ, ﬂ, ß), and an unknown G2 code as _ instead of ?: a service's test asserting them shows what a Minitel shows. An accent takes the byte after it, even a space or a control byte, and a G2 character cut at the end of the content draws nothing.
* **page:** AttributeValues::enum() takes the enum's cases, at least one (enum('color', ...Color::cases())), not its class name (enum('color', Color::class)).
* **message:** Messages::check() takes Message cases (check(...FrameworkMessage::cases())), not enum class names (check(FrameworkMessage::class)).
* **page:** Setup::$keyboard, $localEcho and $scroll are private: send a Setup with toVdt() rather than reading its fields.
* **page:** Display::$elements and the properties of Text, Key, EndKey, Line and Image (image, position) are private or gone: draw them with toVdt() rather than reading their fields.
* **controller:** DisplayPage::$vdt, ChangePage::$route and $parameters, RunCommand::$vdt and $command are private: run a response with continueWith(Flow) rather than reading its fields.
* **page:** Scope::rowOf() is removed: use Scope::rows()->rowOf().
* **page:** ElementBuilder loses isPlacedByRow() and isAllowedInLoop(); it gets checkPlacement(Placement), and build() takes the Placement as its third parameter. Scope::placedByRow() is replaced by Scope::placement().
* **page:** ElementBuilder, AttributeValues and PageXmlException move from MiniPaviService\Page\Parser (and Page\Parser\Element) to MiniPaviService\Page\Building.
* **core:** Service's constructor is now  Service(Sessions $sessions, Messages $messages, ?LoggerInterface $logger = null): build it with new Service(new Sessions($serializer, $router, $maxPageChanges), $messages, $logger) instead of new Service($router, $messages, $serializer, $maxPageChanges, $logger).
* **core:** Key::functionKey() and Key::connectionCode() are removed (FunctionKey's and ConnectionCode's too): use Request::functionKey() and Request::connectionCode(), which stay, or Key::handleWith() with a KeyHandler. GatewayRequest::isConnecting(), isDisconnecting() and isBackgroundCall() are removed, and so is ConnectionCode::isConnection(): compare GatewayRequest::$key with the ConnectionCode cases, or use Key::handleWith().
* **minitel:** Key declares handleWith(KeyHandler): an implementation of Key of a service's own must implement it.
* **minitel:** Gateway\ConnectionCode is now Minitel\ConnectionCode; a service changes its use statements.
* **client:** MiniPaviClient::send() and decoded() are removed (use MiniPaviGateway); MiniPaviExchange and MiniPaviCommandWriter take a MiniPaviGateway instead of a MiniPaviClient.
* **page:** the constructors of Text, Key, EndKey, Line and Image take every value: centered, color, bg, size and fill for Text, color and bg for Key, position (null: the bottom of the screen) and color for EndKey, char and color for Line, position for Image.
* **controller:** Paginator's constructor takes the page's index without default.
* **controller:** a ChangePage to a PaginatedController with PageParameters opens it at that page instead of the first one.
* **vdt:** Screen::of() and Offset read a positioning in digits (US, then 0, 1 or 2 and a digit) as a row, the cursor in column 1, the bytes after it drawn, instead of 4 digits giving the row and the column.
* **vdt:** Screen::of() and Offset ignore a positioning (US) outside the screen, as the Minitel does, instead of putting the cursor in column 1 for column 0, or on a row the screen doesn't have.
* **vdt:** Screen::of() cells and HtmlRenderer show the background colour and masking of the text's zone, as the Minitel does, not those set before each character. Offset writes them only before a delimiter. Screen\Zone's API changed: with() takes the byte only, waits(), delimited() takes the attributes, delimiterCodes() is now delimiterCodesFrom(), isUnderlined() is gone, and on(), showsAs(), shownWith(), attributesAfter() and background() are new.
* **page:** a <background> or <image> file starting with a drive letter and a colon (e.g. C:logo.vdt) or with "\" is refused, by the parser and by schema/page.xsd.
* **vdt:** Vdt::repeat() throws an InvalidValueException for a count below 1, which it used to write as a wrong repeat count.
* **controller:** Response, KeepingResponse, DisplayPage and RunCommand take a TState template, Flow takes a contravariant one, and Controller::run() returns Response<TState>. A service's own responses extend KeepingResponse<TheirState>, its Flows implement Flow<State>, and its methods returning a response declare @return Response<TheirState>, or its static analysis fails.
* **controller:** Response::display(), readInput(), goTo() and connectTo() are removed: use new DisplayPage(), RunCommand::readInput(), new ChangePage() and RunCommand::connectTo(). DisplayPage's and RunCommand's constructors take the content (and command) first, then the state and parameters. ChangePage's $targetParameters is renamed $parameters.
* **core:** reading Context::state() or Context::parameters() now keeps the current route: kept(), and so the serialized context, has it at its initial state, where it used to be left out.
* **client:** HtmlRenderer::place() also returns box-sizing and z-index. It is an inline style, so it overrides an element's own box-sizing and z-index (a page raising an element over the fields needs !important).
* **client:** HtmlRenderer::place() returns position and height as well as left, top and width. It is an inline style, so it overrides an element's own position and height (e.g. a two-row overlay now gets a cell's height).
* **vdt:** $vdt->fromLastClear() is (new ClearScreens())->fromLast($vdt), and $vdt->withoutClear() is (new ClearScreens())->removed($vdt).
* **vdt:** Vdt::screen() and Vdt::offset() are removed: use
* **minitel:** Color::fromIndex() throws InvalidValueException instead of \ValueError for an index other than 0 to 7.
* **core:** Router::route() (and Context::leaveFor()) throw UnknownRouteException instead of \LogicException for an unknown route; UnknownRouteException takes the router's routes too.
* **controller:** new Request() takes its state as its first argument, without default.
* **vdt:** Vdt::position($col, $row) is Vdt::position(new Position($row, $col)), and HtmlRenderer::place($col, $row, $length) is place(new Position($row, $col), $length).
* **testing:** ServiceTester takes the service's ContextSerializer as its second argument (before the Terminal), and Service::restore() is removed.
* **core:** Service::error() is private; call Service::unreadable() for a request that couldn't be read.
* **minitel:** Page\Display\Color is Minitel\Color. Its text() and background() are removed: use Videotex::textColor() and backgroundColor(), which give the sequence as a string (new Vdt(Videotex::textColor($color))).
* **minitel:** Vdt\Screen\Screen::ROWS and COLS are removed; use
* **client:** MiniPaviExchange takes the MiniPaviClient that read the request, as its first parameter.
* Flow::answer() is Flow::respond(), and
* **controller:** RunExternalService is removed; build a RunCommand with a ServiceCallCommand instead. Response::connectTo() returns a RunCommand.
* **gateway:** GatewayResponse loses $next and $directCall, and its $command is a Command, never null (WaitForKeyCommand for none). Flow::answer() takes (Vdt $vdt, Command $command = new WaitForKeyCommand()); a service call is a ServiceCallCommand. RunCommand::$command is a Command. Showing content then sending the next key to another URL, or an input command answered at another URL, can no longer be expressed. Services building responses with
* **page:** an ElementBuilder of a service reports an invalid value with an InvalidValueException or a PageXmlException: a plain \InvalidArgumentException now goes through without the page's file and line. PageFiles::read() throws a PageXmlException for a missing file.

### Features

* add MiniPaviServiceException, implemented by every framework error ([62c5076](https://github.com/remi-san/minipavi-service/commit/62c5076712e780737363a90320766fc5488f3a09)), refs [#180](https://github.com/remi-san/minipavi-service/issues/180)
* **client:** bound the web page's screen before decoding it, and its lines ([0f07cb8](https://github.com/remi-san/minipavi-service/commit/0f07cb8f25bd7c483412097bedaf16dcb9147cc0)), refs [#327](https://github.com/remi-san/minipavi-service/issues/327)
* **client:** post back a compact rewrite of the web page's screen ([d7ee133](https://github.com/remi-san/minipavi-service/commit/d7ee13395702d772e5166c2c2701b4fe80eed4c4))
* **client:** post back a compact rewrite of the web page's screen ([43eabcb](https://github.com/remi-san/minipavi-service/commit/43eabcb982aef0587f27996a76afd653770f3796)), refs [#338](https://github.com/remi-san/minipavi-service/issues/338)
* **client:** refuse a web page posting back a hidden value over 32 KB ([4b717dd](https://github.com/remi-san/minipavi-service/commit/4b717dd62d155d6c9b0dd4b958d155989225a841)), refs [#327](https://github.com/remi-san/minipavi-service/issues/327)
* **client:** send the mask of a field to the MiniPavi gateway ([8020236](https://github.com/remi-san/minipavi-service/commit/802023660b3f0d4d54f3224451470d2665476d2e)), refs [#212](https://github.com/remi-san/minipavi-service/issues/212)
* **client:** serve the HTML view at /web instead of ?web=true ([c8e1525](https://github.com/remi-san/minipavi-service/commit/c8e1525ba57db42eb1a0191a855ad184950a7ecf))
* **client:** show a masked field as a password input in the browser ([ea0dd02](https://github.com/remi-san/minipavi-service/commit/ea0dd02f9b0c145a3f6a4f3177112442fa953ba7)), refs [#212](https://github.com/remi-san/minipavi-service/issues/212)
* **cli:** read the pages with the elements of an --elements file ([d2985ec](https://github.com/remi-san/minipavi-service/commit/d2985eca4f0e66d5311716640b839dc38a1f0e7e))
* **cli:** read the pages with the elements of an --elements file ([8082576](https://github.com/remi-san/minipavi-service/commit/80825769a367d95b2be8bced6fe1670ececac43c)), refs [#4](https://github.com/remi-san/minipavi-service/issues/4)
* **command:** read a form of several named fields (MiniPavi's InputForm) ([d1ca739](https://github.com/remi-san/minipavi-service/commit/d1ca739007f4dbfe3220bc23b4380d44d8a52871))
* **command:** refuse a form's prefill naming a field it doesn't have ([485d79b](https://github.com/remi-san/minipavi-service/commit/485d79b639279f0c435fba2b94d72ca483a2f66f)), refs [#2](https://github.com/remi-san/minipavi-service/issues/2)
* **context:** harden against abuse: refused contexts at warning, one key per service, bounded web posts ([abbc32e](https://github.com/remi-san/minipavi-service/commit/abbc32e917ac04e2c2d252010778e1933ba113ca))
* **context:** log a refused context as a warning, not an error ([6cf2d1b](https://github.com/remi-san/minipavi-service/commit/6cf2d1b476b0d0af2f4c282d646573c8d4ec6971)), refs [#327](https://github.com/remi-san/minipavi-service/issues/327)
* **context:** sign the context's expiry, and document that it can be replayed and read ([7f58ec5](https://github.com/remi-san/minipavi-service/commit/7f58ec554f12609dfe55f08460102e035c01ac01))
* **context:** sign the context's expiry, and refuse it past its lifetime ([3657e03](https://github.com/remi-san/minipavi-service/commit/3657e033291aa7dcb71228bc65c5e84e9d794ec0))
* **context:** throw UnreadableContextException for a context that can't be read ([aec3fb0](https://github.com/remi-san/minipavi-service/commit/aec3fb0d0060b051063dfa1bb22de387d39b97b9)), refs [#180](https://github.com/remi-san/minipavi-service/issues/180)
* **controller:** choose the page a paginated list opens at ([9a86ea2](https://github.com/remi-san/minipavi-service/commit/9a86ea2c2cf20f09eefa16196de4c821e33709e5)), refs [#71](https://github.com/remi-san/minipavi-service/issues/71)
* **http:** add ServiceClient, a client the service is run through ([0bd5347](https://github.com/remi-san/minipavi-service/commit/0bd5347ac94ab39bd0df1cd3ef7a2fc8783cd0a0)), refs [#218](https://github.com/remi-san/minipavi-service/issues/218)
* **http:** build the kernel's clients from a list kept by name ([373653e](https://github.com/remi-san/minipavi-service/commit/373653ebbb70536592a720f7846fc9a889a43e2c))
* **http:** build the kernel's clients from a list kept by name ([169125d](https://github.com/remi-san/minipavi-service/commit/169125dfba0e55db329d7120b8ed199a4b785999)), refs [#218](https://github.com/remi-san/minipavi-service/issues/218)
* **http:** configure the context's lifetime with KernelBuilder ([fecbfe3](https://github.com/remi-san/minipavi-service/commit/fecbfe3b6d8ea0d4cd9f0b669e123de1ad37f4f8)), refs [#285](https://github.com/remi-san/minipavi-service/issues/285)
* **http:** let the Kernel handle a request it is given ([1af9bdc](https://github.com/remi-san/minipavi-service/commit/1af9bdceeb0211f65a9e9775363f3b8709313ea4)), refs [#326](https://github.com/remi-san/minipavi-service/issues/326)
* **http:** log the wired service to a second logger too ([bb5f73e](https://github.com/remi-san/minipavi-service/commit/bb5f73e91926a679e0865048d68dbd2f4239ee83))
* **http:** log to each logger given to the kernel builder ([2b00b3b](https://github.com/remi-san/minipavi-service/commit/2b00b3bbcf3a15c76ff87b9c8c1d5f197b37cd86))
* **http:** require a context key, or an unsigned context said so ([5193b8c](https://github.com/remi-san/minipavi-service/commit/5193b8c1188f18893dfb4693218d57e321a29a4a))
* **http:** set the max page changes and the font through KernelBuilder ([#41](https://github.com/remi-san/minipavi-service/issues/41)) ([9c1e1fb](https://github.com/remi-san/minipavi-service/commit/9c1e1fb991e5a4c8119be8becdffad73ac88b2db))
* **http:** warn on each request when the service's URL comes from the request ([2a6fc50](https://github.com/remi-san/minipavi-service/commit/2a6fc508f9371896ea66e01a6752726e0ed05bc3)), refs [#288](https://github.com/remi-san/minipavi-service/issues/288)
* **minitel:** let a key tell a handler what happened ([3d9b757](https://github.com/remi-san/minipavi-service/commit/3d9b757c733e1d8fdb96baaa3db936de80e0539d))
* **minitel:** mask the characters typed in a field or form field ([3381115](https://github.com/remi-san/minipavi-service/commit/3381115729b6c1d5701127e432ef214dcd84f2cd)), refs [#212](https://github.com/remi-san/minipavi-service/issues/212)
* **minitel:** mask the characters typed in an input or form field ([41fd889](https://github.com/remi-san/minipavi-service/commit/41fd8890843a8f0d73b0a832dbc045ed9c3b763e))
* **minitel:** tell whether two positions are the same cell ([a8517cb](https://github.com/remi-san/minipavi-service/commit/a8517cb5b608652ae6b95c8f2b5c865957aec6c1)), refs [#244](https://github.com/remi-san/minipavi-service/issues/244)
* **page:** forms of named fields (MiniPavi's InputForm) ([b5dde64](https://github.com/remi-san/minipavi-service/commit/b5dde64cd8d08de7371ba7d8a13ddaf464ba9623))
* **page:** give PageXmlParser all the elements of the pages ([a6278ab](https://github.com/remi-san/minipavi-service/commit/a6278ab559db764cdcc7bdb0d139c1fcfad46db4))
* **page:** let a service leave out or replace a framework element ([5c82912](https://github.com/remi-san/minipavi-service/commit/5c82912443659f0cb2ca36fa5f8992f2816399e6)), refs [#5](https://github.com/remi-san/minipavi-service/issues/5)
* **page:** let a service replace or remove a framework page element ([5e61a33](https://github.com/remi-san/minipavi-service/commit/5e61a33bfdf5efde59c9b1509fccac23dc4382ab))
* **page:** make AttributeValues::enum() take the cases it may be ([f76e84d](https://github.com/remi-san/minipavi-service/commit/f76e84d5b201f860219f1d6b61043ab26fe9c4c5))
* **page:** read a page's &lt;form&gt; of named &lt;input&gt; fields ([27bfcf4](https://github.com/remi-san/minipavi-service/commit/27bfcf4ad7d7ebfa4dda8d48f3b33d0a54f28e3c))
* **page:** read and prefill a page's input through InputValues ([931280c](https://github.com/remi-san/minipavi-service/commit/931280c66ab725779d76067edbc26a394a02ee8d))
* **page:** read the mask of an &lt;input&gt; or a form field ([87f1393](https://github.com/remi-san/minipavi-service/commit/87f1393d7b314c13e71af899597468d3e1dff1b8)), refs [#212](https://github.com/remi-san/minipavi-service/issues/212)
* **testing:** report the service's exceptions in ServiceTester ([f83d36f](https://github.com/remi-san/minipavi-service/commit/f83d36fdf1e056b7419b23a9125368f9a644fbac))
* **testing:** report the service's exceptions in ServiceTester ([422a8da](https://github.com/remi-san/minipavi-service/commit/422a8da2c6417284b70261eaebc44650c2301243))
* **vdt:** add typed attribute, colour and clear line factories to Vdt ([d2be546](https://github.com/remi-san/minipavi-service/commit/d2be546a51bf839279861af875d7e0642e5ae7f3)), refs [#243](https://github.com/remi-san/minipavi-service/issues/243)
* **vdt:** bound the cells content may draw ([3c5e5d8](https://github.com/remi-san/minipavi-service/commit/3c5e5d8639086e478e71f03171cdf1cf6be98153)), refs [#341](https://github.com/remi-san/minipavi-service/issues/341)
* **vdt:** model roll mode in the Videotex engine ([a999229](https://github.com/remi-san/minipavi-service/commit/a999229fa21c1251ce18df846a892556ef3fbce0))
* **vdt:** model roll mode in the Videotex engine ([b0b32ef](https://github.com/remi-san/minipavi-service/commit/b0b32efbb8dcd7f888b38ab6d2bdd2ed3e614716))
* **vdt:** write what scrolled where it shows in the compact rewrite ([5017f2e](https://github.com/remi-san/minipavi-service/commit/5017f2e7c774b09031f5e820d17a19d1201b1174)), refs [#345](https://github.com/remi-san/minipavi-service/issues/345)
* **xml:** make XmlDocument and XmlException public API ([216290b](https://github.com/remi-san/minipavi-service/commit/216290b8c952c1aed431cffd4bb6791cafd24b59))
* **xml:** make XmlDocument and XmlException public API ([6dd3350](https://github.com/remi-san/minipavi-service/commit/6dd3350428669a7a2dface70163fe01a528e75fa)), refs [#8](https://github.com/remi-san/minipavi-service/issues/8)


### Bug Fixes

* **ci:** read every commit since the last release for its notes ([96bfa88](https://github.com/remi-san/minipavi-service/commit/96bfa88803474101eb3c677e3e83cdce6dc4ffea)), refs [#357](https://github.com/remi-san/minipavi-service/issues/357)
* **client:** call the service at once in the web view, as the gateway ([49a4c0e](https://github.com/remi-san/minipavi-service/commit/49a4c0e49e02e51ff1b7ea942f141c00837cbed5)), refs [#287](https://github.com/remi-san/minipavi-service/issues/287)
* **client:** close the output buffer when MiniPaviCli's send fails ([f11c710](https://github.com/remi-san/minipavi-service/commit/f11c710157cfc4c001613c624dc2665f98a89646)), refs [#272](https://github.com/remi-san/minipavi-service/issues/272)
* **client:** draw a form without an empty cells' character with dots ([5329b20](https://github.com/remi-san/minipavi-service/commit/5329b2050c32657590d9b9a295b4b9dec9166ae6)), refs [#303](https://github.com/remi-san/minipavi-service/issues/303)
* **client:** hold the lines posted to the fields of the input ([a4326aa](https://github.com/remi-san/minipavi-service/commit/a4326aac6cdf50a449a133fe9fbfb5d2feff831a)), refs [#342](https://github.com/remi-san/minipavi-service/issues/342)
* **client:** hold what the browser posts to the input the service asked for ([8d6a763](https://github.com/remi-san/minipavi-service/commit/8d6a763a3ccf78c2b4ab1ab091e2b96f62a85db1))
* **client:** keep a field's border and stacking in place() ([2510cf2](https://github.com/remi-san/minipavi-service/commit/2510cf29785a0c53a073386baf530a48d8826c20)), refs [#15](https://github.com/remi-san/minipavi-service/issues/15)
* **client:** keep the field drawn as typed in after a response without input ([4872105](https://github.com/remi-san/minipavi-service/commit/4872105edf1d2a49c8d9333ec885c5576698448f)), refs [#303](https://github.com/remi-san/minipavi-service/issues/303)
* **client:** keep the previous context when a response's is empty ([33e22d1](https://github.com/remi-san/minipavi-service/commit/33e22d11e0aabbc1da4b6f47199d136cdd14d8e2)), refs [#302](https://github.com/remi-san/minipavi-service/issues/302)
* **client:** keep the previous context when a response's is empty, in the web view ([1432a3c](https://github.com/remi-san/minipavi-service/commit/1432a3c7340a8cbe4e82c21752fe066e77ce9be3))
* **client:** keep what was typed after a response without input, in the web view ([99a7a5f](https://github.com/remi-san/minipavi-service/commit/99a7a5f437edb0e757d655f8fd2ad6e01797010b))
* **client:** refuse a key the input isn't validated with ([7002b0a](https://github.com/remi-san/minipavi-service/commit/7002b0a09d34b3c666ab96eaa995d2c0095b62c7)), refs [#342](https://github.com/remi-san/minipavi-service/issues/342)
* **client:** refuse a space character the gateway can't write ([ce9e746](https://github.com/remi-san/minipavi-service/commit/ce9e746a6f261c9f5b1c9bb269f0e13423e18ddd))
* **client:** refuse a space character the gateway can't write ([cf10ac8](https://github.com/remi-san/minipavi-service/commit/cf10ac84348ac3877cad7c9f3072750d5ed8a76a)), refs [#321](https://github.com/remi-san/minipavi-service/issues/321)
* **client:** refuse a web view field without an empty cells' character ([2216133](https://github.com/remi-san/minipavi-service/commit/22161339acf72e63e8988514892e149c2f72938a)), refs [#303](https://github.com/remi-san/minipavi-service/issues/303)
* **client:** seal the input the page posts back to its context ([c5985a1](https://github.com/remi-san/minipavi-service/commit/c5985a197ffa5211a64c295dabb8087a6a61d7a0)), refs [#342](https://github.com/remi-san/minipavi-service/issues/342)
* **client:** send the lines typed again after a response without input ([be55c5b](https://github.com/remi-san/minipavi-service/commit/be55c5b1fb2de946fc8f7d56eacbed476a422422))
* **client:** serve the HTML client's font at its own cacheable URL ([f2785e6](https://github.com/remi-san/minipavi-service/commit/f2785e6f79510310a8ad91d40ebcb9e4f6f652f0))
* **client:** show what the Minitel shows in the web view, for row 0 and direct calls ([f141c91](https://github.com/remi-san/minipavi-service/commit/f141c91e4735ee91d599ae7b2da511814b567c49))
* **client:** sign the input the page posts back ([13b481d](https://github.com/remi-san/minipavi-service/commit/13b481d32eb51db207d863e29432646f3a1de8bb)), refs [#342](https://github.com/remi-san/minipavi-service/issues/342)
* **client:** underline a field without taking a pixel from its text ([2ef4bbe](https://github.com/remi-san/minipavi-service/commit/2ef4bbe1590b4a6a1c31bb777520e9e377eed953)), refs [#15](https://github.com/remi-san/minipavi-service/issues/15)
* **cli:** give vdt-offset's bounds from the screen size ([3437bcf](https://github.com/remi-san/minipavi-service/commit/3437bcf532511e04b057b0a2ed191758052fed24)), refs [#319](https://github.com/remi-san/minipavi-service/issues/319)
* **cli:** lint a page it cannot read without PHP's warnings ([3d83e44](https://github.com/remi-san/minipavi-service/commit/3d83e443b8f0a513be0e6751e480b0ce1c856962)), refs [#63](https://github.com/remi-san/minipavi-service/issues/63)
* **cli:** name the type an elements file returns without an article ([983910e](https://github.com/remi-san/minipavi-service/commit/983910e9d7a1ce4901065a78585aa16c93cee954)), refs [#4](https://github.com/remi-san/minipavi-service/issues/4)
* **cli:** refuse an offset of vdt-offset ending with a newline ([da49fb5](https://github.com/remi-san/minipavi-service/commit/da49fb5c9f60720e62e938e925f09a60e412564d)), refs [#69](https://github.com/remi-san/minipavi-service/issues/69)
* **cli:** report a vdt-offset offset that isn't an integer as the others ([238b01c](https://github.com/remi-san/minipavi-service/commit/238b01ce941d68fc3f65644123205d6aa84cfbc9))
* **cli:** report an offset off the screen as a usage error ([5ca39a5](https://github.com/remi-san/minipavi-service/commit/5ca39a52f521e8073c30ff2a53a072b3de984dc5)), refs [#319](https://github.com/remi-san/minipavi-service/issues/319)
* **cli:** write the output file of vdt-offset with --preview ([10280bd](https://github.com/remi-san/minipavi-service/commit/10280bdf8e6be54dcf5b74a6b601e3d4c9661596))
* **cli:** write the output file of vdt-offset with --preview ([212ca8b](https://github.com/remi-san/minipavi-service/commit/212ca8bfcaf2c5acc6498436885633b3e20a1a4e)), refs [#291](https://github.com/remi-san/minipavi-service/issues/291)
* **context:** give the lifetime's maximum from its constant in the error ([80ed6e1](https://github.com/remi-san/minipavi-service/commit/80ed6e1d47217c19555aa0b5a5c68241105a602e)), refs [#285](https://github.com/remi-san/minipavi-service/issues/285)
* **context:** keep a state enum backed by an int across requests ([ee1de6d](https://github.com/remi-san/minipavi-service/commit/ee1de6d93ebc8de5304b144b818ce84fd967d7a1))
* **context:** keep a state enum backed by an int across requests ([b11f79d](https://github.com/remi-san/minipavi-service/commit/b11f79d0673758bdb44049ae2240613b44dfba78)), refs [#268](https://github.com/remi-san/minipavi-service/issues/268)
* **context:** refuse a context without a numeric expiry as forged ([1db73b5](https://github.com/remi-san/minipavi-service/commit/1db73b5bee0897e20b694e27d64675aed4182d59)), refs [#285](https://github.com/remi-san/minipavi-service/issues/285)
* **context:** refuse a context's lifetime over a year ([9393f7e](https://github.com/remi-san/minipavi-service/commit/9393f7ec5271b3502a153505739e4abb4176fc78)), refs [#285](https://github.com/remi-san/minipavi-service/issues/285)
* **controller:** connectTo() sends no context and keeps no state ([65e98eb](https://github.com/remi-san/minipavi-service/commit/65e98ebce16772747e3a3b0cf525674e682f80f6))
* **controller:** fail on a list's page data clashing with the paginator ([d829ed8](https://github.com/remi-san/minipavi-service/commit/d829ed8eb5358ca5b4828595c3683166aa00f26c))
* **controller:** keep no state or parameters for connectTo() ([de99128](https://github.com/remi-san/minipavi-service/commit/de991286d31fb37b24c47d1219e4461844f25985)), refs [#284](https://github.com/remi-san/minipavi-service/issues/284)
* **controller:** open a paginated list at the page it is given ([3c7afb8](https://github.com/remi-san/minipavi-service/commit/3c7afb830e73d86a7b586f62bf6d03937897602b)), refs [#71](https://github.com/remi-san/minipavi-service/issues/71)
* **controller:** read integer text with leading zeros or a plus sign ([990d7a7](https://github.com/remi-san/minipavi-service/commit/990d7a75987957f8d99b171fbe801a95c3858753))
* **controller:** read integer text with leading zeros or a plus sign ([74d55e7](https://github.com/remi-san/minipavi-service/commit/74d55e772258f84b235c5a40b1bae3cdb83a3a2f)), refs [#59](https://github.com/remi-san/minipavi-service/issues/59)
* **controller:** refuse a list's page data clashing with the paginator, name wiredService()'s fallback signer ([c30ba65](https://github.com/remi-san/minipavi-service/commit/c30ba65c4ae231c75236393ebc6971e4f8e9adc2))
* **controller:** send a new session's context with connectTo() ([76384a9](https://github.com/remi-san/minipavi-service/commit/76384a9002a006da01f6019251308803343de529))
* **controller:** send a new session's context with connectTo() ([f8893a7](https://github.com/remi-san/minipavi-service/commit/f8893a7a8fb023f524b54fea666d3eb2ccc7451f)), refs [#317](https://github.com/remi-san/minipavi-service/issues/317)
* **gateway:** limit a response's context to the 64,000 characters kept ([b5ee45e](https://github.com/remi-san/minipavi-service/commit/b5ee45e95ca368394f32027f5f74202e0c0eb476))
* **gateway:** limit a response's context to the 64,000 characters kept ([9685dd5](https://github.com/remi-san/minipavi-service/commit/9685dd5c8c0d9b19394444151f0ab5ab9045e404))
* **gateway:** refuse a context longer than the gateway gives back ([66931f6](https://github.com/remi-san/minipavi-service/commit/66931f622c860158612b623918044ff914759361))
* **gateway:** refuse a context longer than the gateway gives back ([85d232d](https://github.com/remi-san/minipavi-service/commit/85d232d8c626c78562f24ab88f7c64ddcd42dd44)), refs [#269](https://github.com/remi-san/minipavi-service/issues/269)
* **gateway:** send no context with a call to another service ([48e4f50](https://github.com/remi-san/minipavi-service/commit/48e4f5033de37ee045ac76ec8ab1c52756347c44)), refs [#284](https://github.com/remi-san/minipavi-service/issues/284)
* guard ServiceRunner's fallback, Vdt::repeat()'s count and PageFiles' Windows paths ([c3a7a66](https://github.com/remi-san/minipavi-service/commit/c3a7a661dbd20adfd543f9d2e448800d21747070))
* **html:** blink a cell's character only, as the emulator does ([ad2f4bc](https://github.com/remi-san/minipavi-service/commit/ad2f4bc201c16e852f07ce6eea8dc14f7c5b35b5))
* **html:** blink a cell's character only, as the emulator does ([1e4f543](https://github.com/remi-san/minipavi-service/commit/1e4f5436a70bc1f14ce8ceaf4298eb9954751550)), refs [#93](https://github.com/remi-san/minipavi-service/issues/93)
* **http:** answer a 500 when the client can't give an unreadable request's exchange ([8256da9](https://github.com/remi-san/minipavi-service/commit/8256da9dc342e7a0c6b68de70e1ff6bfb066a5c5)), refs [#61](https://github.com/remi-san/minipavi-service/issues/61)
* **http:** close the output buffer, read IPv4-mapped proxies, serve the font and the HTML view at their own paths ([5d8664a](https://github.com/remi-san/minipavi-service/commit/5d8664a8eb52c5d20d96d02b81e9b39f807a03de))
* **http:** drop PATH_INFO from the script's URL, for the font's link too ([da84069](https://github.com/remi-san/minipavi-service/commit/da8406912ccee8bef200fc945c5e44c8f0d766f5))
* **http:** log a page the web client refuses as a warning ([273c4ab](https://github.com/remi-san/minipavi-service/commit/273c4ab540259177891365ff1e9ce7981f1df93c)), refs [#342](https://github.com/remi-san/minipavi-service/issues/342)
* **http:** match an IPv4-mapped proxy address against IPv4 ranges ([b6d3d2f](https://github.com/remi-san/minipavi-service/commit/b6d3d2f921b988c87b47babef5183d230a1d6648)), refs [#272](https://github.com/remi-san/minipavi-service/issues/272)
* **http:** match the font's URL when the server gives it as PATH_INFO ([afeafb8](https://github.com/remi-san/minipavi-service/commit/afeafb86316bb0337b3bf5a8ba94a36378b8eb8b)), refs [#272](https://github.com/remi-san/minipavi-service/issues/272)
* **http:** require the service's URL, or to be told to take it from the request ([d23f724](https://github.com/remi-san/minipavi-service/commit/d23f724c7b4e7f67e987b9863e6fb9b87920fe40))
* **http:** require the service's URL, or to be told to take it from the request ([32a4dea](https://github.com/remi-san/minipavi-service/commit/32a4dea9c3119be7d784a59714ab5854b28cfda1))
* **log:** log the same message for each kind of failure ([bb5239d](https://github.com/remi-san/minipavi-service/commit/bb5239d83b171a35790c2f438755e31c25ba4be6))
* **log:** log the same message for each kind of failure ([47fbc1f](https://github.com/remi-san/minipavi-service/commit/47fbc1f135e89ad31349fbfdf1b7d3ab51e37368)), refs [#6](https://github.com/remi-san/minipavi-service/issues/6)
* **message:** find a malformed placeholder in a message when it is read ([dff0846](https://github.com/remi-san/minipavi-service/commit/dff08462a4ddb7d5871e37798a022bac3207a28c))
* **message:** refuse a malformed placeholder when messages are built ([886d08e](https://github.com/remi-san/minipavi-service/commit/886d08e0f0549e182ba65a667bcca110d00d2438))
* **message:** refuse messages of different enums with the same name ([a34aaaf](https://github.com/remi-san/minipavi-service/commit/a34aaaf919ba82a063c5b7f47f3afd042770245b))
* **message:** refuse messages of different enums with the same name ([fa4677b](https://github.com/remi-san/minipavi-service/commit/fa4677b71c6880b43982cca296af1a53d9aedddf))
* **message:** reject a malformed placeholder when a &lt;message&gt; is read ([af5d723](https://github.com/remi-san/minipavi-service/commit/af5d7235a511e3935377b61b6d7679687d27ef89)), refs [#184](https://github.com/remi-san/minipavi-service/issues/184)
* **minitel:** bound what the user typed to the page's input ([a577425](https://github.com/remi-san/minipavi-service/commit/a57742569798c4b689b3922fa718563b37ca9560))
* **minitel:** bound what was typed in an input field to the field ([ec2bd4d](https://github.com/remi-san/minipavi-service/commit/ec2bd4d2d4f0745bc51a2a11de0452941864913b)), refs [#289](https://github.com/remi-san/minipavi-service/issues/289)
* **minitel:** cut each value of a form to its field's length ([3045280](https://github.com/remi-san/minipavi-service/commit/30452808eb3eb2cee1024807fa4a7248b30e4463)), refs [#289](https://github.com/remi-san/minipavi-service/issues/289)
* **minitel:** refuse input keys the gateway never sends ([4a9faf5](https://github.com/remi-san/minipavi-service/commit/4a9faf523581262cfc19449332be5a9e102c33a0)), refs [#342](https://github.com/remi-san/minipavi-service/issues/342)
* **page:** check foreach items, endkey once per page, and clearer attribute errors ([3709604](https://github.com/remi-san/minipavi-service/commit/37096047bb0c97e1b28d765289a97c46fb9f8ad8))
* **page:** clear a filled wide text's row at normal width ([140683d](https://github.com/remi-san/minipavi-service/commit/140683d27c77c20e4788d1f670348beedab00be9))
* **page:** clear a filled wide text's row at normal width ([45a27b2](https://github.com/remi-san/minipavi-service/commit/45a27b27a02228f5fad3449ee00e6cdccb563678)), refs [#155](https://github.com/remi-san/minipavi-service/issues/155)
* **page:** count the columns of a text as the Minitel shows it ([3215071](https://github.com/remi-san/minipavi-service/commit/3215071085b3d37e646e37341962a778ba6116d8))
* **page:** draw a page in page mode, then switch roll mode on ([14abec4](https://github.com/remi-san/minipavi-service/commit/14abec4f0572fdac74d77d4e0b021805054739b3))
* **page:** draw a page in page mode, then switch roll mode on ([08949f7](https://github.com/remi-san/minipavi-service/commit/08949f72c7d2bb45f620643af6b0de83d016ba7e)), refs [#320](https://github.com/remi-san/minipavi-service/issues/320)
* **page:** find a placeholder in one value, not across two ([73e6048](https://github.com/remi-san/minipavi-service/commit/73e6048d215d0790bce29fc9dc4dd5d1ef30cff4)), refs [#69](https://github.com/remi-san/minipavi-service/issues/69)
* **page:** give an &lt;input&gt; one line by default, as an InputField ([46d8c0b](https://github.com/remi-san/minipavi-service/commit/46d8c0b0ce7ed1ef9a6db030fb9ce5567a6ac2b0))
* **page:** leave out a key badge's cells past the end of its row ([c13dd55](https://github.com/remi-san/minipavi-service/commit/c13dd55f68e0b8607f2f4d89569d6e60220eacd0))
* **page:** leave out a key badge's cells past the end of its row ([09e8f50](https://github.com/remi-san/minipavi-service/commit/09e8f503d8b213d51bbd5f8cf35f3c364c204cdd)), refs [#96](https://github.com/remi-san/minipavi-service/issues/96)
* **page:** make a &lt;line&gt; of any character shown in one cell, G2 too ([83f7c74](https://github.com/remi-san/minipavi-service/commit/83f7c74d19a5b9a0753e2dde5f5234864d11e07e)), refs [#286](https://github.com/remi-san/minipavi-service/issues/286)
* **page:** read a generator once for every &lt;if&gt; and &lt;foreach&gt; ([ba28a57](https://github.com/remi-san/minipavi-service/commit/ba28a575a129c4730abaccd6879cddf6cbe4e363)), refs [#322](https://github.com/remi-san/minipavi-service/issues/322)
* **page:** read only the public properties of a placeholder's object ([1604e41](https://github.com/remi-san/minipavi-service/commit/1604e41d96c2d6c04313d6951e393b6c61a979cb))
* **page:** read only the public properties of a placeholder's object ([3a60537](https://github.com/remi-san/minipavi-service/commit/3a605379c053456bafcf3f8097a0196961c62279)), refs [#16](https://github.com/remi-san/minipavi-service/issues/16)
* **page:** refuse a {{...}} that isn't a placeholder in a page ([735cb5c](https://github.com/remi-san/minipavi-service/commit/735cb5c49b099445deb4945720c95efacece60c1)), refs [#318](https://github.com/remi-san/minipavi-service/issues/318)
* **page:** refuse a &lt;foreach items&gt; that isn't a variable when parsing ([8d6b32f](https://github.com/remi-san/minipavi-service/commit/8d6b32ff4162620a0094cafa5a5e8020ba656557)), refs [#286](https://github.com/remi-san/minipavi-service/issues/286)
* **page:** refuse a key whose label goes past the last column ([88f7433](https://github.com/remi-san/minipavi-service/commit/88f743364b53bc36a933c4d060de799fb65810c2))
* **page:** refuse a key whose label goes past the last column ([c2bf507](https://github.com/remi-san/minipavi-service/commit/c2bf507e33dbda211d671acfdb3b538e95605db1)), refs [#265](https://github.com/remi-san/minipavi-service/issues/265)
* **page:** refuse a second element drawn once per page, as &lt;endkey&gt; ([d74be05](https://github.com/remi-san/minipavi-service/commit/d74be058afe60c4ad79a9703b81a99c6be825972))
* **page:** refuse a text that doesn't fit its row ([4b9559f](https://github.com/remi-san/minipavi-service/commit/4b9559fc269fcbbef9aae284662184af0d80fb4f)), refs [#318](https://github.com/remi-san/minipavi-service/issues/318)
* **page:** refuse malformed placeholders and text that doesn't fit when parsing ([12f791e](https://github.com/remi-san/minipavi-service/commit/12f791e06ac71611ed6d2b7edb2b4413bda90726))
* **page:** refuse Windows absolute paths for a page's files ([f943836](https://github.com/remi-san/minipavi-service/commit/f9438362beec5a98080b4fdcb4891bd982403ed5))
* **page:** report only invalid values as errors of the page ([8e34c28](https://github.com/remi-san/minipavi-service/commit/8e34c28f0c85db1cfcf176debff3fac0268ab274))
* **page:** report only invalid values as errors of the page ([f2129fb](https://github.com/remi-san/minipavi-service/commit/f2129fbdf251e5ba702dda92706f2771f076d742)), refs [#15](https://github.com/remi-san/minipavi-service/issues/15)
* **page:** say a negative or too large number attribute is so ([f1a58c9](https://github.com/remi-san/minipavi-service/commit/f1a58c92099257a52c413d4643a924dc6d118b3e)), refs [#286](https://github.com/remi-san/minipavi-service/issues/286)
* **page:** say in the author's terms why a key label doesn't fit ([d01e027](https://github.com/remi-san/minipavi-service/commit/d01e027104a0772372228f49888bad4de6a7ac97)), refs [#265](https://github.com/remi-san/minipavi-service/issues/265)
* **page:** show a text's background colour on its own characters ([57c8060](https://github.com/remi-san/minipavi-service/commit/57c8060b697fbb138631bf5140adc3e37cdfa214))
* **page:** show a text's background colour on its own characters ([ee72272](https://github.com/remi-san/minipavi-service/commit/ee72272602ab2815bed06bdd4e0cfd4d6b5bb029))
* **page:** take the row of an EndKey, not a position ([58823dc](https://github.com/remi-san/minipavi-service/commit/58823dca36db9e40f05d6e4319f2212b826ae12a))
* **page:** turn the cursor off once per page ([11c7e53](https://github.com/remi-san/minipavi-service/commit/11c7e53878fc5bfcdddee9ee310729035735a032)), refs [#243](https://github.com/remi-san/minipavi-service/issues/243)
* **page:** write no ending space that doesn't fit after a wide text ([d0b7683](https://github.com/remi-san/minipavi-service/commit/d0b7683019c456abf799502211ad6aaddf26fb97)), refs [#92](https://github.com/remi-san/minipavi-service/issues/92)
* **router:** refuse a route added twice ([eedcacd](https://github.com/remi-san/minipavi-service/commit/eedcacdf1406b21ad23e2c2daa09363e9af78b66))
* **router:** refuse a route added twice, and small core design points ([a4107fc](https://github.com/remi-san/minipavi-service/commit/a4107fcc8099e5615666685ca27326f5bf5c0254))
* **testing:** forget what was typed when ServiceTester connects again ([15baf3d](https://github.com/remi-san/minipavi-service/commit/15baf3d6e663d97aca4dbc283724299a8c041d3e)), refs [#290](https://github.com/remi-san/minipavi-service/issues/290)
* **testing:** keep the previous context when a response's is empty ([5dc3b20](https://github.com/remi-san/minipavi-service/commit/5dc3b20329eb949af63c15a48cbf6da2bb432c93))
* **testing:** keep the previous context when a response's is empty ([48cd173](https://github.com/remi-san/minipavi-service/commit/48cd17339ac502ceacab079ac537a38bfb238501)), refs [#305](https://github.com/remi-san/minipavi-service/issues/305)
* **testing:** let a disconnection expected to fail get the error response ([9d9e8f3](https://github.com/remi-san/minipavi-service/commit/9d9e8f3863033f01085fece28c75b40139d80ca7)), refs [#290](https://github.com/remi-san/minipavi-service/issues/290)
* **text:** refuse a trailing newline in a variable's name or path ([38d39d4](https://github.com/remi-san/minipavi-service/commit/38d39d497b945b7f87e82e5d949f7369b1b43961)), refs [#238](https://github.com/remi-san/minipavi-service/issues/238)
* **vdt:** bound the rewrite of a screen scrolled in roll mode ([76ffdcd](https://github.com/remi-san/minipavi-service/commit/76ffdcd59ed810f84a96899a248665ac44f04d35))
* **vdt:** bound the rewrite of a screen scrolled in roll mode ([4824468](https://github.com/remi-san/minipavi-service/commit/4824468e39cf571303ec3fb11e157ced7b9ab5f6)), refs [#349](https://github.com/remi-san/minipavi-service/issues/349)
* **vdt:** count the row above a tall character covers as drawn over ([8a8a2fe](https://github.com/remi-san/minipavi-service/commit/8a8a2fe8b8fa2c9028698afe3ff71461927dc6b7)), refs [#126](https://github.com/remi-san/minipavi-service/issues/126)
* **vdt:** discard double width on the status row, as the Minitel does ([04c98fc](https://github.com/remi-san/minipavi-service/commit/04c98fc59e72bcac1cad384394802b6fe248efbe))
* **vdt:** discard inverse video sent in mosaic, as the Minitel does ([fee8456](https://github.com/remi-san/minipavi-service/commit/fee8456cbe355515cd7a387f5fac3106ae270045)), refs [#26](https://github.com/remi-san/minipavi-service/issues/26)
* **vdt:** discard sizes sent in mosaic, as the Minitel does ([1fa68ef](https://github.com/remi-san/minipavi-service/commit/1fa68efb269836d7d169b5c6209141d4df6cee6c)), refs [#26](https://github.com/remi-san/minipavi-service/issues/26)
* **vdt:** don't draw mosaic characters double height in HTML ([f70af89](https://github.com/remi-san/minipavi-service/commit/f70af89724f9cae12be6d40869a13336f716886e)), refs [#7](https://github.com/remi-san/minipavi-service/issues/7)
* **vdt:** don't move the cursor twice for a tall character on row 1 ([16cf3ee](https://github.com/remi-san/minipavi-service/commit/16cf3ee201bc6528bd2783c12c09ed8414092bd8))
* **vdt:** don't move the cursor twice for a tall character on row 1 ([9d69beb](https://github.com/remi-san/minipavi-service/commit/9d69beb5fd8a91667c12867db20d1beca5bc9a35)), refs [#301](https://github.com/remi-san/minipavi-service/issues/301)
* **vdt:** draw and read the G0 characters the Minitel draws as lines ([9c8f7cd](https://github.com/remi-san/minipavi-service/commit/9c8f7cd3eec4fc334e9c891602e7d8ff1c1f898e))
* **vdt:** draw G0 0x60, 0x7B, 0x7D and 0x7E as lines in the HTML preview ([1f9aabf](https://github.com/remi-san/minipavi-service/commit/1f9aabf070a4780a96caf6704baf806cbf73aed9)), refs [#143](https://github.com/remi-san/minipavi-service/issues/143)
* **vdt:** draw SUB and 0x7F as a full block, as the emulator does ([5a3e404](https://github.com/remi-san/minipavi-service/commit/5a3e4041d8b0cff41a43668a21f0fbfc7727ceab)), refs [#72](https://github.com/remi-san/minipavi-service/issues/72)
* **vdt:** encode ê, M and , which hold a byte MiniPaviCli drops ([97372f9](https://github.com/remi-san/minipavi-service/commit/97372f95eb3cbb6ea8ae165ab47476ca22ac1ccf)), refs [#137](https://github.com/remi-san/minipavi-service/issues/137)
* **vdt:** follow the Minitel's cursor moves on the status row ([1492070](https://github.com/remi-san/minipavi-service/commit/149207021de1dd60a882725a42d289b88a4e6004))
* **vdt:** follow the Minitel's cursor moves on the status row ([f2fa217](https://github.com/remi-san/minipavi-service/commit/f2fa217b274a3ca4c85200d5aeb9dd1d8f67d66c)), refs [#98](https://github.com/remi-san/minipavi-service/issues/98)
* **vdt:** give the text of G0 characters as the Minitel draws them ([e592180](https://github.com/remi-san/minipavi-service/commit/e592180226f9fa8709a599e42fd1f245cb9ae809))
* **vdt:** ignore a positioning outside the screen ([aa42fde](https://github.com/remi-san/minipavi-service/commit/aa42fdec955ebd74db401798a3b324aa5730505a)), refs [#67](https://github.com/remi-san/minipavi-service/issues/67)
* **vdt:** keep a character before a byte that isn't UTF-8 ([b75fb27](https://github.com/remi-san/minipavi-service/commit/b75fb27a980ea8eb53542454b107b2f738de9da8)), refs [#270](https://github.com/remi-san/minipavi-service/issues/270)
* **vdt:** keep a tall CAN's delimiter whose top half still shows ([ef0b79d](https://github.com/remi-san/minipavi-service/commit/ef0b79d1077612532b08e41f7a442ba18cea5edd))
* **vdt:** keep a tall CAN's delimiter whose top half still shows ([1cea9aa](https://github.com/remi-san/minipavi-service/commit/1cea9aa738c6828528a52b98c10b2475dc62fe93)), refs [#162](https://github.com/remi-san/minipavi-service/issues/162)
* **vdt:** keep a tall delimiter whose top half still shows ([56c75cf](https://github.com/remi-san/minipavi-service/commit/56c75cf43d58daa919a721a01bf43f77d851aefc)), refs [#126](https://github.com/remi-san/minipavi-service/issues/126)
* **vdt:** keep row 0 and the last character when trimming at a clear screen ([c99c279](https://github.com/remi-san/minipavi-service/commit/c99c279ff1cdfd53ddde6617c69d8dcac3910af9)), refs [#287](https://github.com/remi-san/minipavi-service/issues/287)
* **vdt:** keep the last scrolling mode in the content written again ([3a13f52](https://github.com/remi-san/minipavi-service/commit/3a13f52a809241fb4fe644a3d39bccc6ce8ead2d)), refs [#338](https://github.com/remi-san/minipavi-service/issues/338)
* **vdt:** keep the zone of the spaces offset() writes again ([add221f](https://github.com/remi-san/minipavi-service/commit/add221f7c0ad0ccacb40903ac2690c05c75730da)), refs [#28](https://github.com/remi-san/minipavi-service/issues/28)
* **vdt:** keep what shows of a character drawn over in column 1 ([71447cb](https://github.com/remi-san/minipavi-service/commit/71447cb7d939cfdac39c60cbf703d705101b1515)), refs [#198](https://github.com/remi-san/minipavi-service/issues/198)
* **vdt:** make background colour and masking zone attributes ([9a8bf6b](https://github.com/remi-san/minipavi-service/commit/9a8bf6b22017d4912b506c6af2ef6826cdd2c1ef))
* **vdt:** make background colour and masking zone attributes ([26d6ccf](https://github.com/remi-san/minipavi-service/commit/26d6ccf4978d853e094aee990bfd336a552fbb98)), refs [#30](https://github.com/remi-san/minipavi-service/issues/30)
* **vdt:** make CAN's first space a delimiter while a zone attribute waits ([2bfe9f2](https://github.com/remi-san/minipavi-service/commit/2bfe9f28a56898d350d61643afbad542ba8153dd)), refs [#28](https://github.com/remi-san/minipavi-service/issues/28)
* **vdt:** move a prior character in column 40 as the space standing in ([ca47654](https://github.com/remi-san/minipavi-service/commit/ca47654cc8508b1a51ff9f1b2caa717423886f22)), refs [#163](https://github.com/remi-san/minipavi-service/issues/163)
* **vdt:** narrow a wide space in the last column moved left ([a976c71](https://github.com/remi-san/minipavi-service/commit/a976c714c382af245b693f066a3a355dc3591550)), refs [#152](https://github.com/remi-san/minipavi-service/issues/152)
* **vdt:** play CAN as the Minitel prints its spaces ([b9091fd](https://github.com/remi-san/minipavi-service/commit/b9091fd29c9f9e3fd5901fd371901b28206f00ee))
* **vdt:** read a positioning in digits as the Minitel does ([51f2323](https://github.com/remi-san/minipavi-service/commit/51f23232d5d6eb3f1a5bc40be0804e25f96c3c2f)), refs [#67](https://github.com/remi-san/minipavi-service/issues/67)
* **vdt:** read SUB as a full block in text, as the preview draws it ([420da16](https://github.com/remi-san/minipavi-service/commit/420da1647213789912d85ac8184b20831dd80b16))
* **vdt:** read SUB as a full block in text, as the preview draws it ([77bc73c](https://github.com/remi-san/minipavi-service/commit/77bc73c2f7166d0e789ce1f2b76065d4a296c08f)), refs [#159](https://github.com/remi-san/minipavi-service/issues/159)
* **vdt:** read SYN (0x16) as SS2, as the emulator does ([e8ca965](https://github.com/remi-san/minipavi-service/commit/e8ca965f0d3acc83f8b2d412ed2144f67803a779))
* **vdt:** read SYN (0x16) as SS2, as the emulator does ([b4e143a](https://github.com/remi-san/minipavi-service/commit/b4e143a1b7e50e2324a027ab31c0c0d18a13e97d)), refs [#139](https://github.com/remi-san/minipavi-service/issues/139)
* **vdt:** refuse an offset that moves a page off the screen ([b79081b](https://github.com/remi-san/minipavi-service/commit/b79081bf4c772c9b9fe7c731e7697a236310217f))
* **vdt:** refuse an offset that moves a page off the screen ([0924d4b](https://github.com/remi-san/minipavi-service/commit/0924d4bc82d4c855ab610b78456fdba8be5a150d))
* **vdt:** repeat a space with REP after a CAN, as the emulator does ([f80c0bf](https://github.com/remi-san/minipavi-service/commit/f80c0bf82386df8aa26fdcd2396589d0c91eba4f))
* **vdt:** repeat a space with REP after a CAN, as the emulator does ([a0dbbe1](https://github.com/remi-san/minipavi-service/commit/a0dbbe1538be7b5e17f020299d07add527aa17d7)), refs [#163](https://github.com/remi-san/minipavi-service/issues/163)
* **vdt:** repeat a space with REP before any character, as the emulator ([7750100](https://github.com/remi-san/minipavi-service/commit/775010081efbcd84bb0f06789fb62c98d7ed7d21)), refs [#163](https://github.com/remi-san/minipavi-service/issues/163)
* **vdt:** restart the zone of the row above in a tall space's top half ([6d3dc62](https://github.com/remi-san/minipavi-service/commit/6d3dc62fb49e17f2c9b90be31b4699bd8e6fcdff))
* **vdt:** restart the zone of the row above in a tall space's top half ([09fd976](https://github.com/remi-san/minipavi-service/commit/09fd976760bee50ca5ec1f95573aca63f2ec8472)), refs [#153](https://github.com/remi-san/minipavi-service/issues/153)
* **vdt:** send   and the narrow no-break space as the closest ASCII ([edb6494](https://github.com/remi-san/minipavi-service/commit/edb6494744890d3eb86c27566398a1055ec2f669)), refs [#270](https://github.com/remi-san/minipavi-service/issues/270)
* **vdt:** send ˜ and À as the Minitel's G2 characters ([d9d8db3](https://github.com/remi-san/minipavi-service/commit/d9d8db3ca8c0f3ab5ba1a57524a29ecf56c3c958)), refs [#137](https://github.com/remi-san/minipavi-service/issues/137)
* **vdt:** send « as the Minitel's «, not Á ([2d5a2af](https://github.com/remi-san/minipavi-service/commit/2d5a2af1ed2a5bd5ba52f825967b1b43a390625c))
* **vdt:** send « as the Minitel's «, not Á ([30a15b4](https://github.com/remi-san/minipavi-service/commit/30a15b41a8809971a4287245c4fde75bb76d6835)), refs [#58](https://github.com/remi-san/minipavi-service/issues/58)
* **vdt:** send text the Minitel doesn't have as it shows it ([a2893f1](https://github.com/remi-san/minipavi-service/commit/a2893f13fc252693a9503176d73be7b44b7bdb4c))
* **vdt:** send text the Minitel doesn't have as one ? per character, as the screen model shows ([0359014](https://github.com/remi-san/minipavi-service/commit/0359014805c13bd9dd0a627174a69bd8dd0449ad))
* **vdt:** send the characters a Minitel shows as _ or ? as something it shows ([47d2bf3](https://github.com/remi-san/minipavi-service/commit/47d2bf3d47b40193cbd490fdb52b84c2fdb4f0fb))
* **vdt:** send the Latin-1 letters a Minitel lacks as their plain letter ([1d40431](https://github.com/remi-san/minipavi-service/commit/1d40431b9cf8406552d6dcd54ae7770df2e5c856)), refs [#137](https://github.com/remi-san/minipavi-service/issues/137)
* **vdt:** send the letters a Minitel shows as _ without their accent ([e6e3251](https://github.com/remi-san/minipavi-service/commit/e6e325178a141128067740e4099503313725febb)), refs [#137](https://github.com/remi-san/minipavi-service/issues/137)
* **vdt:** set the size back to normal on SO and SI, as the Minitel does ([25ab718](https://github.com/remi-san/minipavi-service/commit/25ab71860c26a8118c867317ab274914a832e834)), refs [#26](https://github.com/remi-san/minipavi-service/issues/26)
* **vdt:** show each part of a tall or wide character in its own cell ([24f0bb1](https://github.com/remi-san/minipavi-service/commit/24f0bb1dae3b92899660b1f318b989a9ea419ed2))
* **vdt:** show G2 characters as the minitel does ([abfbbc6](https://github.com/remi-san/minipavi-service/commit/abfbbc6e6ee9fb228302fe908fc0106ba29f60a5))
* **vdt:** show G2 characters as the minitel does ([388384b](https://github.com/remi-san/minipavi-service/commit/388384be915bf2d0c06b1ac75dec9aaad213f1b2))
* **vdt:** show tall and wide characters' parts, and CAN, as the Minitel does ([e757ee3](https://github.com/remi-san/minipavi-service/commit/e757ee3220a32389a613c684520b8e7481b22f49))
* **vdt:** show the zones the columns moved off the screen finally leave ([be2eb0c](https://github.com/remi-san/minipavi-service/commit/be2eb0c7ef8578da194cbe2aa0770130de8379d6))
* **vdt:** show the zones the columns moved off the screen finally leave ([8becdc4](https://github.com/remi-san/minipavi-service/commit/8becdc4f7f39c5435d857ce4468fc14f455bd110)), refs [#126](https://github.com/remi-san/minipavi-service/issues/126)
* **vdt:** split repeats beyond 64 and refuse a count below 1 ([4935bd6](https://github.com/remi-san/minipavi-service/commit/4935bd6fbb7ba1df381099fce28f23ec5d21d456))
* **vdt:** start a lost zone again where nothing is drawn over it ([33495ef](https://github.com/remi-san/minipavi-service/commit/33495ef545cbe76fe7e75dec896bbe31fdfe683e)), refs [#126](https://github.com/remi-san/minipavi-service/issues/126)
* **vdt:** start a tall delimiter's zone on the row above too ([7741336](https://github.com/remi-san/minipavi-service/commit/77413364cce72b0912fc3c47b307f066d727c110))
* **vdt:** start a tall delimiter's zone on the row above too ([34ca127](https://github.com/remi-san/minipavi-service/commit/34ca12720262a0dea2f68bfe5d3078b95d740048))
* **vdt:** start a zone again at a clipped wide character's right half ([c01d29b](https://github.com/remi-san/minipavi-service/commit/c01d29bba29aaeaca7bb1f6af3d8a1da913bf0c3))
* **vdt:** start a zone again at a clipped wide character's right half ([44023f0](https://github.com/remi-san/minipavi-service/commit/44023f0f66d691039e6608983a5a1d34574a98ef)), refs [#170](https://github.com/remi-san/minipavi-service/issues/170)
* **vdt:** start a zone again in the character an offset moves to column 1 ([3157d6f](https://github.com/remi-san/minipavi-service/commit/3157d6fda528fa3c8136992476dc9b1bfcf445ba))
* **vdt:** start a zone again in the character an offset moves to column 1 ([2fa455b](https://github.com/remi-san/minipavi-service/commit/2fa455b1dda5ef8c346da3327126bc328665e5c1)), refs [#198](https://github.com/remi-san/minipavi-service/issues/198)
* **vdt:** start a zone again under a tall cell's top half ([bb72678](https://github.com/remi-san/minipavi-service/commit/bb726783d8ec8cafe8f1d5ae15a2a6b270d05263)), refs [#126](https://github.com/remi-san/minipavi-service/issues/126)
* **vdt:** start CAN's zone before its other spaces are drawn ([aadca72](https://github.com/remi-san/minipavi-service/commit/aadca7208a196d21e461271e4d469e69b94fee2f)), refs [#141](https://github.com/remi-san/minipavi-service/issues/141)
* **vdt:** tell each space of a wide CAN as drawn ([51bf71e](https://github.com/remi-san/minipavi-service/commit/51bf71eea7d05cc44a155f66ee41844ca6a28ac9)), refs [#152](https://github.com/remi-san/minipavi-service/issues/152)
* **vdt:** turn off inverse and underline on SO and SI, as the Minitel does ([f53c4a6](https://github.com/remi-san/minipavi-service/commit/f53c4a607bc8f96a902efc9ebf7227105cb8c8df))
* **vdt:** turn off inverse and underline on SO and SI, as the Minitel does ([88a0417](https://github.com/remi-san/minipavi-service/commit/88a04174a592080d901d9e2799f9b759d034ba9b)), refs [#26](https://github.com/remi-san/minipavi-service/issues/26)
* **vdt:** underline text in zones a delimiter starts ([aca20df](https://github.com/remi-san/minipavi-service/commit/aca20df0ea7e2da13963d5e8c7e5118ae00dafba)), refs [#28](https://github.com/remi-san/minipavi-service/issues/28)
* **vdt:** underline text in zones started by a delimiter, as the Minitel does ([f30ffb3](https://github.com/remi-san/minipavi-service/commit/f30ffb3e0e6e673dc0c7cd5dd4db57b1ad9fc253))
* **vdt:** underline the spaces of an underlined zone in the HTML ([a8b6b44](https://github.com/remi-san/minipavi-service/commit/a8b6b4432b33e1feb6248c2232556df976eac4c6)), refs [#28](https://github.com/remi-san/minipavi-service/issues/28)
* **vdt:** wrap a tall character 2 rows down, as the Minitel does ([542f8a1](https://github.com/remi-san/minipavi-service/commit/542f8a116d1a62e774514081e37785dff83574d8))
* **vdt:** wrap a tall character 2 rows down, as the Minitel does ([1cfc675](https://github.com/remi-san/minipavi-service/commit/1cfc6754d44aa6eed56c63fcb136738ccb5f3cc6)), refs [#7](https://github.com/remi-san/minipavi-service/issues/7)
* **vdt:** write a prior character's lone right half as a narrow REP ([dd4154a](https://github.com/remi-san/minipavi-service/commit/dd4154ad9d4d9d211d2062f4ddd0aa35179c5c1a)), refs [#163](https://github.com/remi-san/minipavi-service/issues/163)
* **vdt:** write a REP before any character as a REP in Offset ([40aa39c](https://github.com/remi-san/minipavi-service/commit/40aa39c307f86a803718fbe0e84f9e3c584d1f6b)), refs [#163](https://github.com/remi-san/minipavi-service/issues/163)
* **vdt:** write a tall cell's top half alone on row 24 as a space ([d844172](https://github.com/remi-san/minipavi-service/commit/d8441724956d3aaf2b1c0a9d08f356860b58d702))
* **vdt:** write a tall cell's top half alone on row 24 as a space ([832f037](https://github.com/remi-san/minipavi-service/commit/832f0370895eb1d05cc199756a932070376d550f)), refs [#173](https://github.com/remi-san/minipavi-service/issues/173)
* **vdt:** write a tall character on row 1 from the last row ([aa12d0a](https://github.com/remi-san/minipavi-service/commit/aa12d0a5d5a2f0f36f86fcfb354e3153a6cd7c54)), refs [#287](https://github.com/remi-san/minipavi-service/issues/287)
* **vdt:** write a wide cell moved into the last column ([915c7c0](https://github.com/remi-san/minipavi-service/commit/915c7c0318ee8585f7af994744b406408a49b338)), refs [#152](https://github.com/remi-san/minipavi-service/issues/152)
* **vdt:** write no REP of 0, and split REPs above 63 in the writer ([914b389](https://github.com/remi-san/minipavi-service/commit/914b3891d919ee4f6e58ba16977a4ccfd7ca3285))
* **vdt:** write no REP of 0, and split REPs above 63 in the writer ([3666459](https://github.com/remi-san/minipavi-service/commit/3666459424e7f0793f1547e182b81a7c635e301a)), refs [#271](https://github.com/remi-san/minipavi-service/issues/271)
* **vdt:** write the right half of a wide character moved off as a space ([8f75cc2](https://github.com/remi-san/minipavi-service/commit/8f75cc228feaac257e74ff96fac6de9e313e14a7)), refs [#152](https://github.com/remi-san/minipavi-service/issues/152)
* **vdt:** write the right half of a wide space moved off the left ([07e6da6](https://github.com/remi-san/minipavi-service/commit/07e6da6f8181d347d043b597a9b2bbb35f0c6393)), refs [#152](https://github.com/remi-san/minipavi-service/issues/152)
* **vdt:** write wide cells moved partly off the screen as the Minitel can show them ([6f88547](https://github.com/remi-san/minipavi-service/commit/6f885478edb4ab8c111b43588935843aa356252e))


### Performance

* **client:** bound the cost of the posted screen, not only its bytes ([95ec803](https://github.com/remi-san/minipavi-service/commit/95ec8032c0f81fc2817ce58181fa740502a301a3))
* **client:** refuse a posted screen drawing more cells than its bytes ([6fc6182](https://github.com/remi-san/minipavi-service/commit/6fc6182e8f1146ec06730e99cd96b2ebf4dbfd60)), refs [#341](https://github.com/remi-san/minipavi-service/issues/341)
* **cli:** read each file once when linting pages ([444f6a4](https://github.com/remi-san/minipavi-service/commit/444f6a4910aee0dd63f15d3d58b1277561aca6af)), refs [#325](https://github.com/remi-san/minipavi-service/issues/325)
* **message:** keep the same messages when no text is added ([cbb4ac9](https://github.com/remi-san/minipavi-service/commit/cbb4ac9040e3ee0bcda6d7dea9306e6c0b8e0670)), refs [#325](https://github.com/remi-san/minipavi-service/issues/325)
* **page:** don't read or move a template's files again at each display ([d1b2ba0](https://github.com/remi-san/minipavi-service/commit/d1b2ba0c6e8e6447c28255e9aaa0712d39f211e8))
* **page:** move each image of a template once to each place ([915f9d5](https://github.com/remi-san/minipavi-service/commit/915f9d57ea1113d7e03f144d85ecd6361d5929c3)), refs [#292](https://github.com/remi-san/minipavi-service/issues/292)
* **page:** read each Videotex file of a page once ([c12929f](https://github.com/remi-san/minipavi-service/commit/c12929fb5d1fe90b0719700fe0e83d377bef8b1e)), refs [#292](https://github.com/remi-san/minipavi-service/issues/292)
* **vdt:** avoid work done again on each byte, cell and file ([710e159](https://github.com/remi-san/minipavi-service/commit/710e159b8764c1cb8bc97addf1951ed611b0dc48))
* **vdt:** bound what a scroll costs the compact rewrite ([bd3150c](https://github.com/remi-san/minipavi-service/commit/bd3150c82570e0eaf0d921165a255959d1138a59)), refs [#345](https://github.com/remi-san/minipavi-service/issues/345)
* **vdt:** keep only what row 0 shows when trimming to the last clear ([154bf43](https://github.com/remi-san/minipavi-service/commit/154bf4322bfef14ab9b73054f1be45210361cee0)), refs [#341](https://github.com/remi-san/minipavi-service/issues/341)
* **vdt:** read an attribute from its byte, without listing them all ([96d2138](https://github.com/remi-san/minipavi-service/commit/96d2138b9d6a3262064c366e8187fe154693da4a)), refs [#325](https://github.com/remi-san/minipavi-service/issues/325)
* **vdt:** walk a row's zones once to show its cells ([656585e](https://github.com/remi-san/minipavi-service/commit/656585e8416c5e52f7379b443e5fb7148e15b584)), refs [#325](https://github.com/remi-san/minipavi-service/issues/325)
* **vdt:** write what the last clear screen leaves once, after playing ([b439ca9](https://github.com/remi-san/minipavi-service/commit/b439ca9b18c3cd6d103c03117c10a587adf92d98)), refs [#341](https://github.com/remi-san/minipavi-service/issues/341)


### Documentation

* build ServiceTester from the KernelBuilder, and require a context key ([b72c0e8](https://github.com/remi-san/minipavi-service/commit/b72c0e8a463b0f9104de8ef86db16f5dad4654dd))
* **page:** say a page is drawn in page mode, then scrolls if asked ([e6388f0](https://github.com/remi-san/minipavi-service/commit/e6388f0048780e36c5893a20121afa0222d8657d)), refs [#320](https://github.com/remi-san/minipavi-service/issues/320)


### Refactoring

* call the service's response to a request a response ([681d7e5](https://github.com/remi-san/minipavi-service/commit/681d7e5e08d6869d10b0cc5bd5378d806b77a688)), refs [#14](https://github.com/remi-san/minipavi-service/issues/14)
* **client:** call MiniPaviCli only from MiniPaviClient ([a503df3](https://github.com/remi-san/minipavi-service/commit/a503df3c355f3ba4edef2104ea94c0709a0aaf4e)), refs [#21](https://github.com/remi-san/minipavi-service/issues/21)
* **client:** give the exchange the service it responds for ([3e7dad6](https://github.com/remi-san/minipavi-service/commit/3e7dad60679caebc4496bf25316a01038cf514be))
* **client:** give the web view's fields their mask and empty cells ([018b452](https://github.com/remi-san/minipavi-service/commit/018b45282faf7d11a00fac6c5c9edc20880fd418))
* **client:** have HtmlForm draw the page a blocked leave shows ([7b7d968](https://github.com/remi-san/minipavi-service/commit/7b7d9689e4e631dd32bc1ea0a816985612bc9e87))
* **client:** keep the context a page posted in its state ([41b58ac](https://github.com/remi-san/minipavi-service/commit/41b58acaad0610d0e7981b72e8794170f72d9137))
* **client:** let HtmlRenderer::place() give all of a field's geometry ([c0da080](https://github.com/remi-san/minipavi-service/commit/c0da0807883ca15d02d60396f5d0d9f4cecefbc1)), refs [#15](https://github.com/remi-san/minipavi-service/issues/15)
* **client:** move HtmlRenderer into Client\Html, beside HtmlForm ([3855a31](https://github.com/remi-san/minipavi-service/commit/3855a31429b3132200560cedb21481d8763a346b))
* **client:** move the Client interfaces from Gateway to Client ([3254be5](https://github.com/remi-san/minipavi-service/commit/3254be54331ef805ac696a4e83dccbdff28c6b3e))
* **client:** put MiniPaviCli behind a MiniPaviGateway ([ed1069f](https://github.com/remi-san/minipavi-service/commit/ed1069f70aaafca188c4b852ee8cd30314cc7398))
* **client:** render the web view's page from its HtmlPageState ([92a7d2b](https://github.com/remi-san/minipavi-service/commit/92a7d2bfe3bc4a1abc3361c2eac90296ed355f20))
* **client:** send each command through its own gateway method ([8817e74](https://github.com/remi-san/minipavi-service/commit/8817e74f1a86c37413f81b58efe6e1a0ae7fb58d))
* **client:** split the HTML and the MiniPavi clients into namespaces ([e1cc60c](https://github.com/remi-san/minipavi-service/commit/e1cc60c26ed19a95d913aa7df4b8cf35c533e708))
* **controller:** build each response from its own class ([#42](https://github.com/remi-san/minipavi-service/issues/42)) ([7360d77](https://github.com/remi-san/minipavi-service/commit/7360d77610997372766dbd7abd3415e83ccaff67))
* **controller:** give a paginated list's other keys to its controller ([8b15128](https://github.com/remi-san/minipavi-service/commit/8b1512821a0853c93c09afde8558e8872b139c87))
* **controller:** give a Paginator its index ([0c4db84](https://github.com/remi-san/minipavi-service/commit/0c4db84e02915480b503d5d2d15e47e2effc106a)), refs [#71](https://github.com/remi-san/minipavi-service/issues/71)
* **controller:** keep ShownPage's paginator private, show its parameters ([1a743a5](https://github.com/remi-san/minipavi-service/commit/1a743a54ec3760226943899ed3dd33543478624e))
* **controller:** make Response an interface ([dc6cb5e](https://github.com/remi-san/minipavi-service/commit/dc6cb5e34f83de35f0e34f20a4e3903c0698b2e3))
* **controller:** make the responses' properties private ([eb460c7](https://github.com/remi-san/minipavi-service/commit/eb460c7f444d887d33e5584086411461ce5494f8))
* **controller:** require the state of a Request ([56a8685](https://github.com/remi-san/minipavi-service/commit/56a86853ba960c1f901e99e3825e2f00cffa5082)), refs [#15](https://github.com/remi-san/minipavi-service/issues/15)
* **controller:** send service calls with RunCommand ([d3acb09](https://github.com/remi-san/minipavi-service/commit/d3acb09dfd0268f7fc44e89911845ce403a4b26f)), refs [#14](https://github.com/remi-san/minipavi-service/issues/14)
* **controller:** show a Paginator's values as public readonly properties ([9279dbd](https://github.com/remi-san/minipavi-service/commit/9279dbd39e10470b603c45354ad51847ae6d4d35))
* **controller:** show a Request's values as public readonly properties ([63b2dca](https://github.com/remi-san/minipavi-service/commit/63b2dca889950022f2035e56bdaed00773e8b663))
* **controller:** type responses by the state they keep ([681b19f](https://github.com/remi-san/minipavi-service/commit/681b19f2de69c50c105522f51957040422c2c415))
* **core:** give an unreadable request its own entry point in Service ([2ba68ec](https://github.com/remi-san/minipavi-service/commit/2ba68ec93367e4677a75cd89b781458725d23f30)), refs [#15](https://github.com/remi-san/minipavi-service/issues/15)
* **core:** give Service the Sessions its requests run in ([1edc13c](https://github.com/remi-san/minipavi-service/commit/1edc13cd347089f6814f45e3e95ce6fac1add4ac))
* **core:** minor cleanups of Context, OffsetWriter and Paginator ([#39](https://github.com/remi-san/minipavi-service/issues/39)) ([9d5eb26](https://github.com/remi-san/minipavi-service/commit/9d5eb26d0b583c2a9418437f16a35e60908a789f))
* **core:** serve a request the way its key says ([d20ca6a](https://github.com/remi-san/minipavi-service/commit/d20ca6abdb0c9780cbbb3496eb191fb852d1022c))
* **core:** split routing and context into namespaces ([8de681b](https://github.com/remi-san/minipavi-service/commit/8de681bf5626a77ae3bc7865ebeb7850cf420b53))
* **core:** throw UnknownRouteException for any unknown route ([0160f21](https://github.com/remi-san/minipavi-service/commit/0160f21dcb004a4697b689636296ea122f4c3c2d)), refs [#15](https://github.com/remi-san/minipavi-service/issues/15)
* **gateway:** give the commands sent to the gateway one type ([9af613c](https://github.com/remi-san/minipavi-service/commit/9af613c1d256563d1d806bc89a8a0d00584c4208)), refs [#14](https://github.com/remi-san/minipavi-service/issues/14)
* **gateway:** move the commands to Gateway\Command ([069a89e](https://github.com/remi-san/minipavi-service/commit/069a89ec4609cb803a395a98808366aa9814179e))
* **html:** show and post back the page's input as an HtmlInput ([6a5bb8a](https://github.com/remi-san/minipavi-service/commit/6a5bb8a4f37eb2f660aa897bb2e733b9e47c2e5f))
* **http:** default the optional logger to a NullLogger ([fb1a511](https://github.com/remi-san/minipavi-service/commit/fb1a5116c1613064d9477935425e070d1a84f566))
* **http:** name wiredService()'s signer as the fallback it is ([5d27d08](https://github.com/remi-san/minipavi-service/commit/5d27d085ac57bfb24fa5d82967be26bdc9a07533))
* **http:** send the status and check for output through HeaderSender ([864064c](https://github.com/remi-san/minipavi-service/commit/864064ca3f4907915536c6d158694723e25cb5f0))
* **http:** take the scheme and host of the service's URLs from an Origin ([5389ccb](https://github.com/remi-san/minipavi-service/commit/5389ccb12c190036dbbaabdf48ef1055ce1964bb))
* **http:** wire a client once the context's signer is chosen ([db13c30](https://github.com/remi-san/minipavi-service/commit/db13c30c80311f1c8e7c8dea1d324c93d847d2ee)), refs [#342](https://github.com/remi-san/minipavi-service/issues/342)
* **message:** make Messages::check() take the messages to check ([6c9898c](https://github.com/remi-san/minipavi-service/commit/6c9898c685893d82a6819b92c3b36224bc917692))
* **message:** throw MessagesException for a message that can't be shown ([f902f2d](https://github.com/remi-san/minipavi-service/commit/f902f2d122bef906d58f862ae471247229fe580d))
* **minitel:** give an input's cursor and empty cells as an InputDisplay ([cc588ea](https://github.com/remi-san/minipavi-service/commit/cc588ea8253994aa8aed285c2313922cf7823f77))
* **minitel:** give the screen size from Minitel\ScreenSize ([797070d](https://github.com/remi-san/minipavi-service/commit/797070d75e9e89cf63327ab7e42948bbc31170f1)), refs [#17](https://github.com/remi-san/minipavi-service/issues/17)
* **minitel:** move Color to Minitel, and its bytes to Videotex ([65cb6b1](https://github.com/remi-san/minipavi-service/commit/65cb6b1de2f0389cf89edb2d57fe5b5e7850bc2e)), refs [#17](https://github.com/remi-san/minipavi-service/issues/17)
* **minitel:** move ConnectionCode next to Key and FunctionKey ([eb6225e](https://github.com/remi-san/minipavi-service/commit/eb6225ed9af536178c45beaae4ac73d5d885f1b0))
* **minitel:** remove the unused isValidatedWith() of the field and form ([e688d04](https://github.com/remi-san/minipavi-service/commit/e688d042a92dc7967e44db57c90d98f3b847f8ef)), refs [#2](https://github.com/remi-san/minipavi-service/issues/2)
* **minitel:** show a Terminal's remote address as a public property ([8ff0373](https://github.com/remi-san/minipavi-service/commit/8ff03737481a77d78a15b2b46f201babdd108c54))
* **minitel:** tell whether two spans overlap in Span ([79922af](https://github.com/remi-san/minipavi-service/commit/79922afeab382400440215bcbd0d214d2a3b26cc)), refs [#242](https://github.com/remi-san/minipavi-service/issues/242)
* **minitel:** throw InvalidValueException for an unknown color index ([2b11f44](https://github.com/remi-san/minipavi-service/commit/2b11f449a377f7b542c6bec9dc6cf4a318cf5197)), refs [#15](https://github.com/remi-san/minipavi-service/issues/15)
* **page:** give a Text its colours and size as one TextStyle ([56df238](https://github.com/remi-san/minipavi-service/commit/56df2387ad9cc52231951361342d8faeeee9ff24))
* **page:** give ForeachNode its loop's attributes as one ForeachLoop ([529ee4e](https://github.com/remi-san/minipavi-service/commit/529ee4e3a777a015a6ab54472517d46ebd42770c))
* **page:** give placement rules apart from the element builders ([fdcb81c](https://github.com/remi-san/minipavi-service/commit/fdcb81c22f53b93affb261476627de472f22b4bb))
* **page:** give the location of errors through XmlLocation ([1397bfc](https://github.com/remi-san/minipavi-service/commit/1397bfc1398aebb3a9665c0e88b1e375f9b44f60))
* **page:** keep the elements' defaults in their builders only ([f1d6f1d](https://github.com/remi-san/minipavi-service/commit/f1d6f1debaf23cb244bed67d6cdf9c2ebee87aa5)), refs [#71](https://github.com/remi-san/minipavi-service/issues/71)
* **page:** keep the rule of a row relative to its item in Rows ([33b6572](https://github.com/remi-san/minipavi-service/commit/33b6572d898bac63cb7dd214a4b10bac8112e861)), refs [#51](https://github.com/remi-san/minipavi-service/issues/51)
* **page:** let an XmlTag list its children, with their location ([b2360b3](https://github.com/remi-san/minipavi-service/commit/b2360b37ece569625aac3bbcb49ccdc395f4b646))
* **page:** let element builders place themselves or refuse a loop ([ba04397](https://github.com/remi-san/minipavi-service/commit/ba04397429640cea596a47affed462891ee5916b))
* **page:** make Display's and its elements' properties private ([de39685](https://github.com/remi-san/minipavi-service/commit/de39685464396cea3f854382f8e182375de98c6a))
* **page:** make Setup's properties private ([577c626](https://github.com/remi-san/minipavi-service/commit/577c6265dc423fe7835d1fc2c2d87c4b49d23e59))
* **page:** move what builders and templates share to Page\Building ([e24b8b9](https://github.com/remi-san/minipavi-service/commit/e24b8b90dd0320f8c16a96cb01b809555666fe5f))
* **page:** read a text's size as a CharacterSize, without Size ([ceba1d1](https://github.com/remi-san/minipavi-service/commit/ceba1d103b681599af80be3d1b6011dc6299916a))
* **page:** read an element of a loop on the last row ([de8b293](https://github.com/remi-san/minipavi-service/commit/de8b2935fccf611586b78a1b13c9aad794730173)), refs [#318](https://github.com/remi-san/minipavi-service/issues/318)
* **page:** rename TagPosition::inLoop() to enteringLoop() ([dfb6e4f](https://github.com/remi-san/minipavi-service/commit/dfb6e4f5cbb21123fb701e0cd623345032b37e61))
* **page:** take a Closure in XmlTag::check() ([228956c](https://github.com/remi-san/minipavi-service/commit/228956c5cc12b31543a9a78bf7f2849bae034d93))
* **page:** write an optional attribute in one place ([542fb42](https://github.com/remi-san/minipavi-service/commit/542fb422132eb16acb24bf4274fd318f0b73c14b))
* **testing:** build ServiceTester from the service's KernelBuilder ([33cc184](https://github.com/remi-san/minipavi-service/commit/33cc1843e5c9650921700df80d846e65d45c87f6))
* **testing:** build the tester's service with buildService() ([232cc81](https://github.com/remi-san/minipavi-service/commit/232cc81321b889320eb62582d9090d4010222675))
* **testing:** read the context back through the ContextSerializer ([8662e80](https://github.com/remi-san/minipavi-service/commit/8662e80ac06ba98bfdd79871943770e86bf3b694)), refs [#15](https://github.com/remi-san/minipavi-service/issues/15)
* **text:** check a text's placeholders with Placeholders::check() ([83ef74d](https://github.com/remi-san/minipavi-service/commit/83ef74de07365fa3b64bb05ff289d0c687665cd8))
* throw InvalidValueException for the values the framework refuses ([32b41b8](https://github.com/remi-san/minipavi-service/commit/32b41b8aafa824580b107a3a9292d4c9cd34ab59))
* **vdt:** blank a span of the screen in Screen ([7e33b8f](https://github.com/remi-san/minipavi-service/commit/7e33b8fdf44a2561e6499463287ed62519aa72a0)), refs [#303](https://github.com/remi-san/minipavi-service/issues/303)
* **vdt:** diff the attributes in the Writer's AttributeChanges ([ea98bb3](https://github.com/remi-san/minipavi-service/commit/ea98bb38d6c9cefd9b9c06b976e2518ab8a92804)), refs [#217](https://github.com/remi-san/minipavi-service/issues/217)
* **vdt:** draw and move content with Screen and Offset, not Vdt ([3c4fabc](https://github.com/remi-san/minipavi-service/commit/3c4fabc2bb8c6afc7af718a0c85e3f4f2fa98516)), refs [#15](https://github.com/remi-san/minipavi-service/issues/15)
* **vdt:** give each screen cell the part of its character it shows ([c01541f](https://github.com/remi-san/minipavi-service/commit/c01541f4308e48a9daa4605259a1ba783e705091))
* **vdt:** give the cursor's position as a Position ([e076b09](https://github.com/remi-san/minipavi-service/commit/e076b092c7099ee16bdae6e6e50f97854afce012))
* **vdt:** mark the writer internal, writing for page mode ([b80c369](https://github.com/remi-san/minipavi-service/commit/b80c369fe96537948b2806d1cf1d1c88f329038c)), refs [#320](https://github.com/remi-san/minipavi-service/issues/320)
* **vdt:** move the player and the writers out of the Vdt root ([fe925e5](https://github.com/remi-san/minipavi-service/commit/fe925e5ee2f0cb8d945d2daa472a886d4bee9a0a))
* **vdt:** move what clear screens do to Vdt\ClearScreens ([508d2e4](https://github.com/remi-san/minipavi-service/commit/508d2e42ddac871e73980aaa975d38af45ab86cb)), refs [#15](https://github.com/remi-san/minipavi-service/issues/15)
* **vdt:** take a Position in Vdt::position() and HtmlRenderer::place() ([473a169](https://github.com/remi-san/minipavi-service/commit/473a1693b136bd50c15b02f53d0cd1123a2cee40)), refs [#15](https://github.com/remi-san/minipavi-service/issues/15)
* **vdt:** the character set as an enum, not a byte ([13fa715](https://github.com/remi-san/minipavi-service/commit/13fa715c2f27731f2def9677d8304cf1a57c03af)), refs [#186](https://github.com/remi-san/minipavi-service/issues/186)
* **vdt:** work out a delimiter's zone attributes in the Writer ([24807d1](https://github.com/remi-san/minipavi-service/commit/24807d18bca6191d9336a55a7957f87fd757ebde)), refs [#217](https://github.com/remi-san/minipavi-service/issues/217)
* **vdt:** write a colour only with its attribute ([1e45820](https://github.com/remi-san/minipavi-service/commit/1e45820a79224c212c883b777953cd2abd154141))
* **vdt:** write an attribute only with its class ([79f94b0](https://github.com/remi-san/minipavi-service/commit/79f94b00812782416dbb6d802e593bf6d0296ef0))

---
This PR was generated with [Release Please](https://github.com/googleapis/release-please). See [documentation](https://github.com/googleapis/release-please#release-please).