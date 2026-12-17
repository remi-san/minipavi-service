# Getting started

## Starting from the skeleton

[remi-san/minipavi-service-skeleton](https://github.com/remi-san/minipavi-service-skeleton) is
a service to start from: a home page asking for the user's name and greeting them, with its
controller, messages, container and functional test. It requires a minor release of the
framework (`^0.N`, [updated](https://github.com/remi-san/minipavi-service-skeleton/blob/main/docs/checks.md#updating-the-framework)
as a service chooses), and signs the context with `CONTEXT_SECRET`
([The context and its secret](service.md#the-context-and-its-secret)). Its README says how
to create a service from it, and how to run it on a local MiniPavi stack:

```sh
composer create-project remi-san/minipavi-service-skeleton MyService --stability=dev
```

## Concepts

A MiniPavi gateway sits between the Minitel and the service: it calls the service over HTTP
on each key the user presses, and shows the Videotex content the service responds with.

- A **request** of the gateway (a `GatewayRequest`) carries the key pressed, what the user
  typed, and the context the service gave back with its previous response.
- The **router** sends it to the **controller** of the user's current route, one per screen:
  a small state machine, which gets a `Request` and returns a **response**
  ([Controllers](controllers.md)).
- A response shows a **page**, described in XML ([Pages](pages.md)) or drawn as
  [Videotex](videotex.md), and says what the gateway does next: wait for a key, read what the
  user types, call another service.
- The **context** keeps each route's state and parameters from one request to the next. It
  travels with the gateway, signed so that the user can't change it
  ([The context and its secret](service.md#the-context-and-its-secret)).
- The texts shown are **messages**, read by name from XML files ([Messages](messages.md)).

## How a request flows

1. `public/index.php` builds the router and the messages, and runs the `Kernel` that
   `KernelBuilder` builds ([Writing a service](service.md)).
2. The `Kernel` reads the HTTP request; the `Dispatcher` gives it to its client: the gateway's
   requests to `MiniPaviClient`, browsers asking for `/web` to `HtmlClient`, which shows the
   screen as an HTML page, the other browsers to the emulator
   ([Clients](service.md#clients)).
3. The client reads it into a `GatewayRequest`; the `Service` restores the user's context,
   and runs the controller of the current route
   ([`Service`](service.md#service)).
4. The controller returns a response: one that changes page runs another controller at once,
   the others end the request.
5. The `Service` gives the client a `GatewayResponse` (the Videotex, the context, the command
   of what comes next), which the client sends back.

The `Service` does no I/O, so a service is tested without the gateway, with `ServiceTester`
([Testing a service](testing.md)).

## The namespaces a service uses

The framework's code is in the `MiniPaviService` namespace:

| Namespace | For |
|---|---|
| `MiniPaviService` | the `Controller` and `Page` interfaces, and the exception every error of the framework implements ([Errors](errors.md)) |
| `Http\` | the entry point: `KernelBuilder` and the `Kernel` ([Writing a service](service.md)) |
| `Core\` | the `Service`, the router (`Core\Routing\RouterBuilder`) and the context |
| `Controller\` | `AbstractController`, `Request`, the responses, the states and parameters, pagination ([Controllers](controllers.md)) |
| `Page\` | the pages, their XML parser and their display elements ([Pages](pages.md)) |
| `Message\` | the messages shown on screen ([Messages](messages.md)) |
| `Minitel\` | the user's terminal, its keys, and the input fields and forms |
| `Vdt\` | Videotex content ([Videotex content](videotex.md)) |
| `Gateway\` | the gateway's requests, responses and commands |
| `Client\` | the clients of the gateway and of browsers |
| `Xml\`, `Io\` | reading XML files and files ([XML files of a service](errors.md#xml-files-of-a-service), [Reading files](messages.md#reading-files)) |
| `Testing\` | `ServiceTester`, for the service's tests ([Testing a service](testing.md)) |

The full table, with the layers they form, is in the [contributor docs](https://github.com/remi-san/minipavi-service/blob/main/CONTRIBUTING.md#layers-and-namespaces).
