// Warden IRC Services <https://github.com/TehPeGaSuS/warden>
//
// Copyright (C) 2026 Warden Contributors
//
// Warden is free software. You can use, modify, and/or distribute it under the
// terms of version 2 of the GNU General Public License. See docs/LICENSE.txt
// for the complete terms of this license and docs/AUTHORS.txt for a list of
// contributors.
//
// SPDX-License-Identifier: GPL-2.0-only

#pragma once

// Confirmation links for emails. By default these point at the web portal's
// confirmation pages (webportal/ in the source tree) under mail:weburl,
// carrying the nick and the code; the page confirms only when the user
// presses its Confirm button. A module may provide WebLink::Service to put
// its own links in the emails instead -- which is what the webcpanel module
// did before it was removed in 1.1.0.

namespace WebLink
{
	// What a link confirms.
	enum class Type
	{
		REGISTER,  // nickserv/confirm/register
		EMAIL,     // nickserv/confirm/email
		RESETPASS, // nickserv/confirm/resetpass, then a new password
	};

	class Service
		: public ::Service
	{
	public:
		Service(Module *o)
			: ::Service(o, "WebLink::Service", "weblink")
		{
		}

		// Creates a link for the given nick and confirmation code, valid for
		// expiry seconds, replacing any earlier link of the same type for that
		// account. Returns an empty string if links are not configured.
		virtual Warden::string Create(Type type, const NickAlias *na, const Warden::string &code, time_t expiry) = 0;
	};

	// Percent-encodes a value for a URL query string.
	inline Warden::string QueryEncode(const Warden::string &value)
	{
		static const char hex[] = "0123456789ABCDEF";
		Warden::string encoded;
		for (const auto c : value)
		{
			const auto uc = static_cast<unsigned char>(c);
			if (isalnum(uc) || c == '-' || c == '.' || c == '_' || c == '~')
				encoded += c;
			else
			{
				encoded += '%';
				encoded += hex[uc >> 4];
				encoded += hex[uc & 0x0F];
			}
		}
		return encoded;
	}

	// The link for a confirmation email, or an empty string.
	inline Warden::string Create(Type type, const NickAlias *na, const Warden::string &code, time_t expiry)
	{
		static ServiceReference<Service> service("WebLink::Service", "weblink");
		if (service)
			return service->Create(type, na, code, expiry);

		// Nothing provides the service: link to the web portal's pages.
		auto weburl = Config->GetBlock("mail").Get<const Warden::string>("weburl");
		while (!weburl.empty() && weburl[weburl.length() - 1] == '/')
			weburl.erase(weburl.length() - 1);
		if (weburl.empty() || !na)
			return "";

		const char *page = "confirm-register.php";
		if (type == Type::EMAIL)
			page = "confirm-email.php";
		else if (type == Type::RESETPASS)
			page = "reset-password.php";
		return weburl + "/" + page + "?nick=" + QueryEncode(na->nick) + "&code=" + QueryEncode(code);
	}
}
