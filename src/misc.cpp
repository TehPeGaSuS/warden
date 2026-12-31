// Warden IRC Services <https://github.com/TehPeGaSuS/warden>
//
// Copyright (C) 2003-2026 Anope Contributors
// Copyright (C) 2026 Warden Contributors
//
// Warden is free software. You can use, modify, and/or distribute it under the
// terms of version 2 of the GNU General Public License. See docs/LICENSE.txt
// for the complete terms of this license and docs/AUTHORS.txt for a list of
// contributors.
//
// Based on the original code of Epona by Lara
// Based on the original code of Services by Andy Church
//
// SPDX-License-Identifier: GPL-2.0-only

#include "services.h"
#include "build.h"
#include "modules.h"
#include "lists.h"
#include "config.h"
#include "bots.h"
#include "language.h"
#include "regexpr.h"
#include "sockets.h"

#include <cerrno>
#include <climits>
#include <limits>
#include <numeric>
#include <random>
#include <filesystem>
#include <sys/stat.h>
#include <sys/types.h>
#ifndef _WIN32
#include <sys/socket.h>
#include <netdb.h>
# ifdef __APPLE__
#  include <sys/random.h>
# endif
#endif

NumberList::NumberList(const Warden::string &list, bool descending) : desc(descending)
{
	Warden::string error;
	commasepstream sep(list);
	Warden::string token;

	sep.GetToken(token);
	if (token.empty())
		token = list;
	do
	{
		size_t t = token.find('-');

		if (t == Warden::string::npos)
		{
			if (auto num = Warden::TryConvert<unsigned>(token, &error))
			{
				if (error.empty())
				{
					numbers.insert(num.value());
					if (numbers.size() >= MAX_NUMBERS)
						return;
				}
			}
			else
			{
				error = "1";
			}

			if (!error.empty())
			{
				if (!this->InvalidRange(list))
				{
					is_valid = false;
					return;
				}
			}
		}
		else
		{
			Warden::string error2;
			auto n1 = Warden::TryConvert<unsigned>(token.substr(0, t), &error);
			auto n2 = Warden::TryConvert<unsigned>(token.substr(t + 1), &error);
			if (n1.has_value() && n2.has_value())
			{
				auto num1 = n1.value();
				auto num2 = n2.value();
				if (error.empty() && error2.empty())
				{
					num2 = std::min<unsigned>(std::numeric_limits<unsigned>::max() - 1, num2);
					for (unsigned i = num1; i <= num2; ++i)
					{
						numbers.insert(i);
						if (numbers.size() >= MAX_NUMBERS)
							return;
					}
				}
			}
			else
			{
				error = "1";
			}

			if (!error.empty() || !error2.empty())
			{
				if (!this->InvalidRange(list))
				{
					is_valid = false;
					return;
				}
			}
		}
	} while (sep.GetToken(token));
}

void NumberList::Process()
{
	if (!is_valid)
		return;

	if (this->desc)
	{
		for (auto it = numbers.rbegin(), it_end = numbers.rend(); it != it_end; ++it)
			this->HandleNumber(*it);
	}
	else
	{
		for (unsigned int number : numbers)
			this->HandleNumber(number);
	}
}

void NumberList::HandleNumber(unsigned)
{
}

bool NumberList::InvalidRange(const Warden::string &)
{
	return true;
}

ListFormatter::ListFormatter(NickCore *acc) : nc(acc)
{
}

ListFormatter &ListFormatter::AddColumn(const Warden::string &name)
{
	this->columns.push_back(name);
	return *this;
}

void ListFormatter::AddEntry(const ListEntry &entry)
{
	this->entries.push_back(entry);
}

bool ListFormatter::IsEmpty() const
{
	return this->entries.empty();
}

void ListFormatter::SendTo(CommandSource &source)
{
	const auto *sourcenc = flexiblerow ? source.GetAccount() : nullptr;
	if (sourcenc ? sourcenc->HasExt("NS_FLEXIBLE") : false)
		SendFlexible(source);
	else
		SendFixed(source);
}

namespace
{
	// A row too long for linelength (e.g. a long topic) wraps with the same
	// two-space indent as a list continuation line, not at the left edge.
	void SendRow(CommandSource &source, const Warden::string &row, size_t max_length)
	{
		const auto max_bytes = LineWrapper::MessageBytes(source.service, source.GetUser());
		if (row.utf8length() <= max_length && row.length() <= max_bytes)
		{
			source.Reply(row);
			return;
		}

		LineWrapper lw(row, max_length - 2, max_bytes - 2);
		Warden::string line;
		for (auto first = true; lw.GetLine(line); first = false)
		{
			if (first)
				source.Reply(line);
			else if (!line.empty() && line[0] == '\x11')
				source.Reply("\x11  " + line.substr(1)); // Keep the indent inside monospace.
			else
				source.Reply("  " + line);
		}
	}
}

void ListFormatter::SendFixed(CommandSource &source)
{
	const auto *monospace = source.nc && source.GetAccount()->HasExt("NS_MONOSPACE") ? "\021" : "";

	// Leave out columns that are empty in every entry (e.g. an unused
	// Description), so they don't take space or force a line break.
	std::vector<Warden::string> columns;
	for (const auto &column : this->columns)
	{
		auto used = this->entries.empty();
		for (auto &entry : this->entries)
		{
			if (!entry[column].empty())
			{
				used = true;
				break;
			}
		}
		if (used)
			columns.push_back(column);
	}

	std::vector<Warden::string> tcolumns;
	std::map<Warden::string, size_t> lengths;
	std::set<Warden::string> breaks;
	for (const auto &column : columns)
	{
		tcolumns.emplace_back(Language::Translate(this->nc, column.c_str()));
		lengths[column] = tcolumns.back().utf8length();
	}
	for (auto &entry : this->entries)
	{
		for (const auto &column : columns)
		{
			if (entry[column].utf8length() > lengths[column])
				lengths[column] = entry[column].utf8length();
		}
	}

	// Break before a column that would make the line too long, in the order
	// the columns are shown.
	const auto max_length = LineWrapper::ConfigLength();
	// The last column (often free text such as a topic or reason) stays on the
	// row if a useful amount of room is left; SendRow wraps its overflow.
	static constexpr size_t min_last_width = 20;
	size_t total_length = 0;
	for (const auto &column : columns)
	{
		const auto width = lengths[column] + (total_length ? 2 : 0);
		const auto last = &column == &columns.back();
		const auto fits = last
			? total_length + 2 + std::min(lengths[column], min_last_width) <= max_length
			: total_length + width <= max_length;
		if (total_length && !fits)
		{
			breaks.insert(column);
			total_length = 2 + lengths[column];
		}
		else
			total_length += width;
	}

	/* Only put a list header if more than 1 column */
	if (columns.size() > 1)
	{
		Warden::string s = monospace;
		for (unsigned i = 0; i < columns.size(); ++i)
		{
			if (breaks.count(columns[i]))
			{
				source.Reply(s);
				s = Warden::Format("%s  ", monospace);
			}
			else if (!s.empty())
				s += "  ";
			s += tcolumns[i];
			if (i + 1 != columns.size())
				for (auto j = tcolumns[i].utf8length(); j < lengths[columns[i]]; ++j)
					s += " ";
		}
		source.Reply(s);
	}

	// A row still too long (e.g. a long topic) wraps with the same indent as
	// a continuation line instead of starting at the left edge.
	for (auto &entry : this->entries)
	{
		Warden::string s = monospace;
		for (unsigned j = 0; j < columns.size(); ++j)
		{
			if (breaks.count(columns[j]))
			{
				// Nothing left to show on a continuation line: stop here.
				auto rest = false;
				for (auto k = j; k < columns.size() && !rest; ++k)
					rest = !entry[columns[k]].empty();
				if (!rest)
					break;
				SendRow(source, s, max_length);
				s = Warden::Format("%s  ", monospace);
			}
			else if (!s.empty())
				s += "  ";
			s += entry[columns[j]];
			if (j + 1 != columns.size())
				for (auto k = entry[columns[j]].utf8length(); k < lengths[columns[j]]; ++k)
					s += " ";
		}
		SendRow(source, s, max_length);
	}
}

void ListFormatter::SendFlexible(CommandSource &source)
{
	for (auto &entry : entries)
	{
		// Build a map that we can template from.
		Warden::map<Warden::string> variables;
		for (const auto &[ekey, evalue] : entry)
		{
			const auto tkey = ekey.lower().replace_all_cs(" ", "_");
			variables[tkey] = evalue;
		}

		const auto row = this->flexiblerow(entry);
		const auto *translated_row = Language::Translate(this->nc, row.c_str());
		SendRow(source, Warden::Template(translated_row, variables),
			LineWrapper::ConfigLength());
	}
}

void ListFormatter::SetFlexible(const Warden::string &format)
{
	this->flexiblerow = [format](const ListEntry &) { return format; };
}

void ListFormatter::SetFlexible(const FlexibleFormatFn &formatter)
{
	this->flexiblerow = formatter;
}

InfoFormatter::InfoFormatter(NickCore *acc) : nc(acc)
{
}

void InfoFormatter::SendTo(CommandSource &source)
{
	const auto *sourcenc = source.GetAccount();
	const auto flexible = sourcenc ? sourcenc->HasExt("NS_FLEXIBLE") : false;
	const auto *monospace = !flexible && sourcenc && sourcenc->HasExt("NS_MONOSPACE") ? "\021" : "";

	if (!this->options.empty())
	{
		std::sort(this->options.begin(), this->options.end());

		auto &optstr = (*this)[_("Options")];
		for (const auto &option : this->options)
		{
			if (!optstr.empty())
				optstr += ", ";
			optstr += option;
		}
	}

	for (const auto &[key, value] : this->replies)
	{
		if (flexible)
		{
			source.Reply("\002%s\002: %s", key.c_str(),
				Language::Translate(this->nc, value.c_str()));
		}
		else
		{
			Warden::string padding(longest - key.utf8length(), ' ');
			source.Reply("%s%s: %s%s", monospace, key.c_str(), padding.c_str(),
				Language::Translate(this->nc, value.c_str()));
		}
	}
}

Warden::string &InfoFormatter::operator[](const Warden::string &key)
{
	Warden::string tkey = Language::Translate(this->nc, key.c_str());
	if (tkey.utf8length() > this->longest)
		this->longest = tkey.utf8length();
	this->replies.emplace_back(tkey, "");
	return this->replies.back().second;
}

void InfoFormatter::AddOption(const Warden::string &opt)
{
	this->options.push_back(Language::Translate(nc, opt.c_str()));
}

ExampleWrapper &ExampleWrapper::AddEntry(const Warden::string &example, const Warden::string &desc, const Warden::string &priv)
{
	auto &entry = entries.emplace_back();
	entry.example = example;
	entry.description = desc;
	entry.privilege = priv;
	return *this;
}

void ExampleWrapper::SendTo(CommandSource &source)
{
	const auto *sourcenc = source.GetAccount();
	const auto flexible = sourcenc ? sourcenc->HasExt("NS_FLEXIBLE") : false;
	const auto *monospace = !flexible && sourcenc && sourcenc->HasExt("NS_MONOSPACE") ? "\021" : "";

	const auto max_length = LineWrapper::ConfigLength();

	auto header = true;
	for (const auto &entry : entries)
	{
		if (!entry.privilege.empty() && !source.HasPriv(entry.privilege))
			continue;

		if (header)
		{
			source.Reply(" ");
			source.Reply(_("Examples:"));
			header = false;
		}

		const auto *trans_example = source.Translate(entry.example);
		const auto *trans_description = source.Translate(entry.description);
		if (flexible)
		{
			source.Reply("\002%s%s%s\002: %s", source.command.c_str(), *trans_example ? " " : "",
				trans_example, trans_description);
		}
		else
		{
			source.Reply(" ");
			const auto full_example = Warden::Format("%s%s%s", source.command.c_str(),
				*trans_example ? " " : "", trans_example);

			LineWrapper elw(full_example, max_length - 2);
			for (Warden::string line; elw.GetLine(line); )
				source.Reply("%s  \002%s\002", monospace, line.c_str());

			LineWrapper dlw(trans_description, max_length - 4);
			for (Warden::string line; dlw.GetLine(line); )
				source.Reply("%s    %s", monospace, line.c_str());
		}
	}
}

void HelpWrapper::AddEntry(const Warden::string &name, const Warden::string &desc)
{
	entries.emplace_back(name, desc);
	if (name.utf8length() > longest)
		longest = name.utf8length();
}

void HelpWrapper::SendTo(CommandSource &source)
{
	const auto *sourcenc = source.GetAccount();
	const auto flexible = sourcenc ? sourcenc->HasExt("NS_FLEXIBLE") : false;
	const auto *monospace = !flexible && sourcenc && sourcenc->HasExt("NS_MONOSPACE") ? "\021" : "";

	// Keep room for the description even when a command name is very long.
	const auto base_length = LineWrapper::ConfigLength();
	const auto max_length = base_length > longest + 28 ? base_length - longest - 8 : 20;

	for (const auto &[entry_name, entry_desc] :  entries)
	{
		const auto *trans_desc = source.Translate(entry_desc);
		if (flexible)
		{
			source.Reply("\002%s\002: %s", entry_name.c_str(), trans_desc);
		}
		else
		{
			LineWrapper lw(trans_desc, max_length);
			Warden::string line;

			Warden::string padding(longest - entry_name.utf8length(), ' ');
			if (lw.GetLine(line))
			{
				source.Reply("%s    %s%s    %s", monospace, entry_name.nobreak().c_str(),
					padding.c_str(), line.c_str());
			}

			padding = Warden::string(longest, ' ');
			while (lw.GetLine(line))
				source.Reply("%s    %s    %s", monospace, padding.c_str(), line.c_str());
		}
	}
};

size_t LineWrapper::ConfigLength()
{
	const auto length = Config->GetBlock("options").Get<size_t>("linelength", "100");
	if (!length)
		return SIZE_MAX / 2; // No limit: only the server's byte limit applies.
	return std::max<size_t>(length, 40);
}

size_t LineWrapper::MessageBytes(const User *source, const User *target)
{
	if (!source || !target)
		return DEFAULT_MAX_BYTES;

	// What the target's client receives; a little spare for a nick change on
	// the way or a server that pads the prefix.
	const auto mask = std::max(source->GetMask().length(), source->GetDisplayedMask().length());
	const auto prefix = 1 + mask + 9 /* " PRIVMSG " */ + target->nick.length() + 2 /* " :" */;
	const auto overhead = prefix + 2 /* CRLF */ + 16;
	return overhead < 512 - 100 ? 512 - overhead : 100;
}

LineWrapper::LineWrapper(const Warden::string &t, size_t ml, size_t mb)
	: max_length(ml ? ml : LineWrapper::ConfigLength())
	, max_bytes(mb ? mb : DEFAULT_MAX_BYTES)
	, text(t)
{
}

bool LineWrapper::GetLine(Warden::string &out)
{
	out.clear();
	if (text.empty())
		return false;

	// Start by copying all of the formatting from the previous line
	// onto this one.
	for (const auto &fmt : formatting)
		out.append(fmt);

	// Indexes into text are offset by this much in out (anope/anope#637).
	const auto prefix_length = out.length();

	// The current printable length of the output.
	size_t current_length = 0;

	// Whether a newline was encountered or we hit the max line length.
	bool forced_linebreak = false;

	// The index of the last space we can split on.
	size_t last_space = 0;

	// Whether last_space is set: it can be 0 (e.g. a leading newline).
	bool has_break = false;

	// Formatting which has been seen since the last space.
	std::vector<Warden::string> uncertain_formatting;

	auto toggle_formatting = [this, &uncertain_formatting](const Warden::string &fmt)
	{
		auto it = std::find_if(formatting.begin(), formatting.end(), [&fmt](const auto &f) {
			return f[0] == fmt[0];
		});
		if (it == formatting.end())
		{
			formatting.push_back(fmt);
			uncertain_formatting.push_back(fmt);
		}
		else
		{
			uncertain_formatting.push_back(*it);
			formatting.erase(it);
		}
	};

	size_t idx = 0;
	for ( ; idx < text.length(); ++idx)
	{
		// Only stop at the start of a character, never inside a multibyte one.
		const auto char_start = (static_cast<unsigned char>(text[idx]) & 0xC0) != 0x80;
		if (char_start && (current_length >= max_length || out.length() >= max_bytes))
		{
			// Formatting since the last space moves to the next line with the
			// rest of the word; with no space, the word is cut here and keeps it.
			if (has_break)
			{
				// toggle_formatting() appends to uncertain_formatting, which
				// would invalidate the iterators of a loop over it.
				const auto formatting_to_toggle = uncertain_formatting;
				for (const auto &uf : formatting_to_toggle)
					toggle_formatting(uf);
			}

			forced_linebreak = true;
			break; // Max length reached.
		}

		auto chr = text[idx];
		switch (chr)
		{
			case '\x02': // IRC bold
			case '\x1D': // IRC italic
			case '\x11': // IRC monospace
			case '\x16': // IRC reverse
			case '\x1E': // IRC strikethrough
			case '\x1F': // IRC underline
			{
				// These formatting characters are a simple toggle.
				toggle_formatting(chr);
				out.push_back(chr);
				break;
			}

			case '\x03': // Color
			{
				// At most \x03NN,NN: stop before the first byte that isn't part
				// of it, so it is kept as text.
				const auto start = idx;
				while (idx + 1 < text.length() && idx + 1 - start < 6)
				{
					chr = text[idx + 1];
					if (chr != ',' && (chr < '0' || chr > '9'))
						break;
					idx++;
				}

				auto color = text.substr(start, idx - start + 1);
				toggle_formatting(color);
				out.append(color);
				break;
			}
			case '\x04': // Hex color
			{
				// At most \x04RRGGBB,RRGGBB, as above.
				const auto start = idx;
				while (idx + 1 < text.length() && idx + 1 - start < 14)
				{
					chr = text[idx + 1];
					if (chr != ',' && (chr < '0' || chr > '9') && (chr < 'A' || chr > 'F') && (chr < 'a' || chr > 'f'))
						break;
					idx++;
				}

				auto color = text.substr(start, idx - start + 1);
				toggle_formatting(color);
				out.append(color);
				break;
			}

			case '\x0A': // Forced newline (line feed)
			case '\x0D': // Forced newline (carriage return)
			{
				formatting.clear();
				last_space = idx;
				has_break = true;
				forced_linebreak = true;
				break;
			}

			case '\x0F': // IRC reset.
			{
				// Nothing before it is still open, so a wrap must not
				// restore any of it either.
				formatting.clear();
				uncertain_formatting.clear();
				out.push_back(chr);
				break;
			}

			case '\x1B': // Non-breaking space
			{
				// There aren't any single byte non-breaking spaces so we use
				// a substitute for that purpose.
				current_length++;
				out.push_back(' ');
				break;
			}

			case '\x20': // Breaking space.
			{

				// Unlike above we can split on this.
				last_space = idx;
				has_break = true;
				uncertain_formatting.clear();
				current_length++;
				out.push_back(' ');
				break;
			}

			default: // Non-formatting character.
				// UTF-8 continuation bytes are part of the previous character.
				if ((static_cast<unsigned char>(chr) & 0xC0) != 0x80)
					current_length++;
				out.push_back(chr);
				break;
		}

		if (forced_linebreak)
			break;
	}

	if (forced_linebreak)
	{
		if (!has_break)
		{
			// No space to break on: cut the word here and keep the rest of
			// it, unlike a space or newline, which is dropped.
			text.erase(0, idx);
			out.erase(prefix_length + idx);
		}
		else
		{
			text.erase(0, last_space + 1);
			out.erase(std::min(prefix_length + last_space, out.length()));
		}
	}
	else
	{
		// We either reached to the end of the text without needing to line wrap or
		// we encountered a word so big that it couldn't be linewrapped.
		text.clear();
	}

	return true;
}


bool Warden::IsFile(const Warden::string &filename)
{
	struct stat fileinfo;
	return stat(filename.c_str(), &fileinfo) == 0;
}

time_t Warden::DoTime(const Warden::string &s)
{
	if (s.empty())
		return 0;

	Warden::string end;
	auto amount = Warden::Convert<int>(s, -1, &end);
	if (!end.empty())
	{
		switch (end[0])
		{
			case 's':
				return amount;
			case 'm':
				return amount * 60;
			case 'h':
				return amount * 3600;
			case 'd':
				return amount * 86400;
			case 'w':
				return amount * 86400 * 7;
			case 'y':
				return amount * 86400 * 365;
			default:
				break;
		}
	}

	return amount;
}

Warden::string Warden::Duration(time_t t, const NickCore *nc, bool round)
{
	if (round)
	{
		// This will get inlined when compiled with optimisations.
		auto nearest = [](auto timeleft, auto roundto) {
			if ((timeleft % roundto) <= (roundto / 2))
				return timeleft - (timeleft % roundto);
			return timeleft - (timeleft % roundto) + roundto;
		};

		// In order to get a shorter result we round to the nearest period.
		if (t >= 31536000)
			t = nearest(t, 86400); // Nearest day if its more than a year
		else if (t >= 86400)
			t = nearest(t, 3600); // Nearest hour if its more than a day
		else if (t >= 3600)
			t = nearest(t, 60); // Nearest minute if its more than an hour
	}

	/* We first calculate everything */
	time_t years = t / 31536000;
	time_t days = (t / 86400) % 365;
	time_t hours = (t / 3600) % 24;
	time_t minutes = (t / 60) % 60;
	time_t seconds = (t) % 60;

	Warden::string buffer;
	if (years)
	{
		buffer = Warden::Format(Language::Translate(nc, years, N_("%lld year", "%lld years")), (long long)years);
	}
	if (days)
	{
		buffer += buffer.empty() ? "" : ", ";
		buffer += Warden::Format(Language::Translate(nc, days, N_("%lld day", "%lld days")), (long long)days);
	}
	if (hours)
	{
		buffer += buffer.empty() ? "" : ", ";
		buffer += Warden::Format(Language::Translate(nc, hours, N_("%lld hour", "%lld hours")), (long long)hours);
	}
	if (minutes)
	{
		buffer += buffer.empty() ? "" : ", ";
		buffer += Warden::Format(Language::Translate(nc, minutes, N_("%lld minute", "%lld minutes")), (long long)minutes);
	}
	if (seconds || buffer.empty())
	{
		buffer += buffer.empty() ? "" : ", ";
		buffer += Warden::Format(Language::Translate(nc, seconds, N_("%lld second", "%lld seconds")), (long long)seconds);
	}
	return buffer;
}

Warden::string Warden::strftime(time_t t, const NickCore *nc, bool short_output)
{
	static ExtensibleRef<Warden::string> timezone("timezone");
	if (nc)
	{
		Language::SetLocale(nc->language.c_str());
		auto *tz = timezone ? timezone->Get(nc) : nullptr;
		setenv("TZ", tz ? tz->c_str() : "UTC", 1);
		tzset();
	}

	char buf[256];
	const auto *ts = nc ? localtime(&t) : gmtime(&t);
	if (!ts || !strftime(buf, sizeof(buf), "%c", ts))
		snprintf(buf, sizeof(buf), "(invalid timestamp)");

	if (nc)
	{
		unsetenv("TZ");
		tzset();
		Language::ResetLocale();
	}

	if (short_output)
		return buf;
	else if (t < Warden::CurTime)
		return Warden::Format(Language::Translate(nc, _("%s (%s ago)")), buf, Duration(Warden::CurTime - t, nc, true).c_str());
	else if (t > Warden::CurTime)
		return Warden::Format(Language::Translate(nc, _("%s (%s from now)")), buf, Duration(t - Warden::CurTime, nc, true).c_str(), nc);
	else
		return Warden::Format(Language::Translate(nc, _("%s (now)")), buf);
}

Warden::string Warden::Expires(time_t expires, const NickCore *nc)
{
	if (!expires)
		return Language::Translate(nc, NO_EXPIRE);

	if (expires <= Warden::CurTime)
		return Language::Translate(nc, _("expires momentarily"));

	auto duration = Warden::Duration(expires - Warden::CurTime, nc, true);
	return Warden::Format(Language::Translate(nc, _("expires in %s")), duration.c_str());
}

bool Warden::Match(const Warden::string &str, const Warden::string &mask, bool case_sensitive, bool use_regex)
{
	size_t s = 0, m = 0, str_len = str.length(), mask_len = mask.length();

	if (use_regex && mask_len >= 2 && mask[0] == '/' && mask[mask.length() - 1] == '/')
	{
		Warden::string stripped_mask = mask.substr(1, mask_len - 2);
		// This is often called with the same mask multiple times in a row, so cache it
		static Regex *r = NULL;

		if (r == NULL || r->GetExpression() != stripped_mask)
		{
			ServiceReference<RegexProvider> provider("Regex", Config->GetBlock("options").Get<const Warden::string>("regexengine"));
			if (provider)
			{
				try
				{
					delete r;
					r = NULL;
					// This may throw
					r = provider->Compile(stripped_mask);
				}
				catch (const RegexException &ex)
				{
					Log(LOG_DEBUG) << ex.GetReason();
				}
			}
			else
			{
				delete r;
				r = NULL;
			}
		}

		if (r != NULL && r->Matches(str))
			return true;

		// Fall through to non regex match
	}

	while (s < str_len && m < mask_len && mask[m] != '*')
	{
		char string = str[s], wild = mask[m];
		if (case_sensitive)
		{
			if (wild != string && wild != '?')
				return false;
		}
		else
		{
			if (Warden::tolower(wild) != Warden::tolower(string) && wild != '?')
				return false;
		}

		++m;
		++s;
	}

	size_t sp = Warden::string::npos, mp = Warden::string::npos;
	while (s < str_len)
	{
		char string = str[s], wild = mask[m];
		if (wild == '*')
		{
			if (++m == mask_len)
				return 1;

			mp = m;
			sp = s + 1;
		}
		else if (case_sensitive)
		{
			if (wild == string || wild == '?')
			{
				++m;
				++s;
			}
			else
			{
				m = mp;
				s = sp++;
			}
		}
		else
		{
			if (Warden::tolower(wild) == Warden::tolower(string) || wild == '?')
			{
				++m;
				++s;
			}
			else
			{
				m = mp;
				s = sp++;
			}
		}
	}

	if (m < mask_len && mask[m] == '*')
		++m;

	return m == mask_len;
}

bool Warden::Encrypt(const Warden::string &src, Warden::string &dest)
{
	EventReturn MOD_RESULT;
	FOREACH_RESULT(OnEncrypt, MOD_RESULT, (src, dest));
	return MOD_RESULT == EVENT_ALLOW &&!dest.empty();
}

Warden::string Warden::Format(const char *fmt, ...)
{
	Warden::string buf;
	WARDEN_FORMAT(fmt, fmt, buf);
	return buf;
}

Warden::string Warden::Format(va_list &valist, const char *fmt)
{
	if (!fmt || !fmt[0])
		return "";

	static std::vector<char> buffer(512);
	while (true)
	{
		va_list newvalist;
		va_copy(newvalist, valist);
		auto vsnret = vsnprintf(&buffer[0], buffer.size(), fmt, newvalist);
		va_end(newvalist);

		if (vsnret > 0 && static_cast<size_t>(vsnret) < buffer.size())
			break;

		buffer.resize(buffer.size() * 2);
	}

	return Warden::string(&buffer[0]);
}

Warden::string Warden::Hex(const Warden::string &data)
{
	const char hextable[] = "0123456789abcdef";

	size_t l = data.length();
	Warden::string rv;
	for (size_t i = 0; i < l; ++i)
	{
		unsigned char c = data[i];
		rv += hextable[c >> 4];
		rv += hextable[c & 0xF];
	}
	return rv;
}

Warden::string Warden::Hex(const char *data, unsigned len)
{
	const char hextable[] = "0123456789abcdef";

	Warden::string rv;
	for (size_t i = 0; i < len; ++i)
	{
		unsigned char c = data[i];
		rv += hextable[c >> 4];
		rv += hextable[c & 0xF];
	}
	return rv;
}

void Warden::Unhex(const Warden::string &src, Warden::string &dest)
{
	size_t len = src.length();
	Warden::string rv;
	for (size_t i = 0; i + 1 < len; i += 2)
	{
		char h = Warden::tolower(src[i]), l = Warden::tolower(src[i + 1]);
		unsigned char byte = (h >= 'a' ? h - 'a' + 10 : h - '0') << 4;
		byte += (l >= 'a' ? l - 'a' + 10 : l - '0');
		rv += byte;
	}
	dest = rv;
}

void Warden::Unhex(const Warden::string &src, char *dest, size_t sz)
{
	Warden::string d;
	Warden::Unhex(src, d);

	memcpy(dest, d.c_str(), std::min(d.length() + 1, sz));
}

int Warden::LastErrorCode()
{
#ifndef _WIN32
	return errno;
#else
	return GetLastError();
#endif
}

bool Warden::MigrateFromAnope(const Warden::string &newpath, const Warden::string &oldpath)
{
	std::error_code ec;
	if (std::filesystem::exists(newpath.str(), ec) || !std::filesystem::exists(oldpath.str(), ec))
		return false;

	std::filesystem::copy_file(oldpath.str(), newpath.str(), ec);
	if (ec)
	{
		Log() << "Unable to copy " << oldpath << " to " << newpath << ": " << ec.message();
		return false;
	}

	Log() << "Copied " << oldpath << " to " << newpath << " (Anope name). The original is kept; remove it once you no longer need to go back to Anope.";
	return true;
}

Warden::string Warden::LastError()
{
	const auto errcode = LastErrorCode();
	if (!errcode)
		return "";

#ifndef _WIN32
	return strerror(errcode);
#else
	char errmsg[1024];
	if (FormatMessageA(FORMAT_MESSAGE_FROM_SYSTEM | FORMAT_MESSAGE_IGNORE_INSERTS, nullptr, errcode, MAKELANGID(LANG_NEUTRAL, SUBLANG_DEFAULT), (LPSTR)errmsg, _countof(errmsg), nullptr) == 0)
		sprintf_s(errmsg, _countof(errmsg), "Error code: %d", errcode);
	return errmsg;
#endif
}

Warden::string Warden::Version()
{
#ifdef VERSION_GIT
	return Warden::ToString(VERSION_MAJOR) + "." + Warden::ToString(VERSION_MINOR) + "." + Warden::ToString(VERSION_PATCH) + VERSION_EXTRA + " (" + VERSION_GIT + ")";
#else
	return Warden::ToString(VERSION_MAJOR) + "." + Warden::ToString(VERSION_MINOR) + "." + Warden::ToString(VERSION_PATCH) + VERSION_EXTRA;
#endif
}

Warden::string Warden::VersionShort()
{
	return Warden::ToString(VERSION_MAJOR) + "." + Warden::ToString(VERSION_MINOR) + "." + Warden::ToString(VERSION_PATCH);
}

Warden::string Warden::VersionBuildString()
{
#if REPRODUCIBLE_BUILD
	auto s = Warden::Format("build #%u", BUILD);
#else
	auto s = Warden::Format("build #%u, compiled %s", BUILD, BUILD_DATE);
#endif
	Warden::string flags;

#if DEBUG_BUILD
	flags += "D";
#endif
#ifdef VERSION_GIT
	flags += "G";
#endif
#if REPRODUCIBLE_BUILD
	flags += "R";
#endif
#ifdef _WIN32
	flags += "W";
#endif

	if (!flags.empty())
		s += ", flags " + flags;

	return s;
}

Warden::VersionComponent Warden::VersionMajor() { return VERSION_MAJOR; }
Warden::VersionComponent Warden::VersionMinor() { return VERSION_MINOR; }
Warden::VersionComponent Warden::VersionPatch() { return VERSION_PATCH; }

Warden::string Warden::RemoveFormatting(const Warden::string &buf)
{
	Warden::string newbuf;
	for (size_t idx = 0; idx < buf.length(); )
	{
		switch (buf[idx])
		{
			case '\x02': // Bold
			case '\x1D': // Italic
			case '\x11': // Monospace
			case '\x16': // Reverse
			case '\x1E': // Strikethrough
			case '\x1F': // Underline
			case '\x0F': // Reset
				idx++;
				break;

			case '\x03': // Color
			{
				const auto start = idx;
				while (++idx < buf.length() && idx - start < 6)
				{
					const auto chr = buf[idx];
					if (chr != ',' && (chr < '0' || chr > '9'))
						break;
				}
				break;
			}
			case '\x04': // Hex Color
			{
				const auto start = idx;
				while (++idx < buf.length() && idx - start < 14)
				{
					const auto chr = buf[idx];
					if (chr != ',' && (chr < '0' || chr > '9') && (chr < 'A' || chr > 'F') && (chr < 'a' || chr > 'f'))
						break;
				}
				break;
			}

			default: // Non-formatting character.
				newbuf.push_back(buf[idx++]);
				break;
		}
	}
	return newbuf;
}

Warden::string Warden::ReplaceUnsafe(const Warden::string &text)
{
	Warden::string newtext;
	for (auto chr : text)
	{
		if (chr == '\0' || chr == '\n' || chr == '\r')
			chr = ' ';
		newtext.push_back(chr);
	}
	return newtext;
}

Warden::string Warden::Resolve(const Warden::string &host, int type)
{
	std::vector<Warden::string> results = Warden::ResolveMultiple(host, type);
	return results.empty() ? host : results[0];
}

std::vector<Warden::string> Warden::ResolveMultiple(const Warden::string &host, int type)
{
	std::vector<Warden::string> results;

	addrinfo hints;
	memset(&hints, 0, sizeof(hints));
	hints.ai_family = type;

	Log(LOG_DEBUG_2) << "Resolver: BlockingQuery: Looking up " << host;

	addrinfo *addrresult = NULL;
	if (getaddrinfo(host.c_str(), NULL, &hints, &addrresult) == 0)
	{
		for (addrinfo *thisresult = addrresult; thisresult; thisresult = thisresult->ai_next)
		{
			sockaddrs addr;
			memcpy(static_cast<void*>(&addr), thisresult->ai_addr, thisresult->ai_addrlen);

			results.push_back(addr.addr());
			Log(LOG_DEBUG_2) << "Resolver: " << host << " -> " << addr.addr();
		}

		freeaddrinfo(addrresult);
	}

	return results;
}

Warden::string Warden::Random(size_t len)
{
	char chars[] = {
		'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l',
		'm', 'n', 'o', 'p', 'q', 'r', 's', 't', 'u', 'v', 'w', 'x', 'y',
		'z', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L',
		'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W', 'X', 'Y',
		'Z', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'
	};
	Warden::string buf;
	for (size_t i = 0; i < len; ++i)
		buf.append(chars[Warden::RandomNumber() % sizeof(chars)]);
	return buf;
}

int Warden::RandomNumber()
{
#if HAVE_GETENTROPY
	int result;
	if (getentropy(&result, sizeof(result)) == 0)
		return result;
#endif

#if HAVE_ARC4RANDOM_UNIFORM
	return (int)arc4random_uniform((uint32_t)RAND_MAX + 1U);
#else
	static std::random_device device;
	static std::mt19937 engine(device());
	static std::uniform_int_distribution<int> dist(INT_MIN, INT_MAX);
	return dist(engine);
#endif
}

// Implementation of https://en.wikipedia.org/wiki/Levenshtein_distance
size_t Warden::Distance(const Warden::string &s1, const Warden::string &s2)
{
	if (s1.empty())
		return s2.length();
	if (s2.empty())
		return s1.length();

	std::vector<size_t> costs(s2.length() + 1);
	std::iota(costs.begin(), costs.end(), 0);

	size_t i = 0;
	for (const auto c1 : s1)
	{
		costs[0] = i + 1;
		size_t corner = i;
		size_t j = 0;
		for (const auto &c2 : s2)
		{
			size_t upper = costs[j + 1];
			if (c1 == c2)
				costs[j + 1] = corner;
			else
			{
				size_t t = upper < corner ? upper : corner;
				costs[j + 1] = (costs[j] < t ? costs[j] : t) + 1;
			}
			corner = upper;
			j++;
		}
		i++;
	}
	return costs[s2.length()];
}

void Warden::UpdateTime()
{
#ifdef _WIN32
	SYSTEMTIME st;
	GetSystemTime(&st);

	CurTime = time(nullptr);
	CurTimeNs = st.wMilliseconds;
#elif HAVE_CLOCK_GETTIME
	struct timespec ts;
	clock_gettime(CLOCK_REALTIME, &ts);

	CurTime = ts.tv_sec;
	CurTimeNs = ts.tv_nsec;
#else
	struct timeval tv;
	gettimeofday(&tv, nullptr);

	CurTime = tv.tv_sec;
	CurTimeNs = tv.tv_usec * 1000;
#endif
}

Warden::string Warden::Expand(const Warden::string &base, const Warden::string &fragment)
{
	if (fragment.empty())
		return ""; // We can't expand an empty fragment.

	// The fragment is an absolute path, don't modify it.
	if (std::filesystem::path(fragment.str()).is_absolute())
		return fragment;

#ifdef _WIN32
	static constexpr const char separator = '\\';
#else
	static constexpr const char separator = '/';
#endif

	// The fragment is relative to a home directory, expand that.
	if (!fragment.compare(0, 2, "~/", 2))
	{
		const auto *homedir = getenv("HOME");
		if (homedir && *homedir)
			return Warden::Format("%s%c%s", homedir, separator, fragment.c_str() + 2);
	}

	return Warden::Format("%s%c%s", base.c_str(), separator, fragment.c_str());
}

Warden::string Warden::FormatCTCP(const Warden::string &name, const Warden::string &value)
{
	if (value.empty())
		return Warden::Format("\1%s\1", name.c_str());

	return Warden::Format("\1%s %s\1", name.c_str(), value.c_str());
}

Warden::string Warden::FormatISO8601(time_t ts, unsigned long long ms)
{
	static time_t last_ts = -1;
	static unsigned long long last_ms = -1;
	static Warden::string timestamp;
	if (ts != last_ts || ms != last_ms)
	{
		last_ts = ts;
		last_ms = ms;
		char timebuf[32];
		const auto *tm = gmtime(&ts);
		strftime(timebuf, sizeof(timebuf), "%Y-%m-%dT%H:%M:%S", tm);
		timestamp = Warden::Format("%s.%03lldZ", timebuf, ms);
	}
	return timestamp;
}


bool Warden::ParseCTCP(const Warden::string &text, Warden::string &name, Warden::string &body)
{
	// According to draft-oakley-irc-ctcp-02 a valid CTCP must begin with SOH and
	// contain at least one octet which is not NUL, SOH, CR, LF, or SPACE. As most
	// of these are restricted at the protocol level we only need to check for SOH
	// and SPACE.
	if (text.length() < 2 || text[0] != '\x1' || text[1] == '\x1' || text[1] == ' ')
	{
		name.clear();
		body.clear();
		return false;
	}

	auto end_of_name = text.find(' ', 2);
	auto end_of_ctcp = *text.rbegin() == '\x1' ? 1 : 0;
	if (end_of_name == std::string::npos)
	{
		// The CTCP only contains a name.
		name = text.substr(1, text.length() - 1 - end_of_ctcp);
		body.clear();
		return true;
	}

	// The CTCP contains a name and a body.
	name = text.substr(1, end_of_name - 1);

	auto start_of_body = text.find_first_not_of(' ', end_of_name + 1);
	if (start_of_body == std::string::npos)
	{
		// The CTCP body is provided but empty.
		body.clear();
		return true;
	}

	// The CTCP body provided was non-empty.
	body = text.substr(start_of_body, text.length() - start_of_body - end_of_ctcp);
	return true;
}

Warden::string Warden::Template(const Warden::string &str, const Warden::map<Warden::string> &vars)
{
	Warden::string out;
	for (size_t idx = 0; idx < str.length(); ++idx)
	{
		if (str[idx] != '{')
		{
			out.push_back(str[idx]);
			continue;
		}

		for (size_t endidx = idx + 1; endidx < str.length(); ++endidx)
		{
			if (str[endidx] == '}')
			{
				if (endidx - idx == 1)
				{
					// foo{}bar is an escape of foo{bar
					out.push_back('{');
					idx = endidx;
					break;
				}

				auto varname = str.substr(idx + 1, endidx - idx - 1).trim();
				if (varname.length() > 1 && (varname[0] == '?' || varname[0] == '!'))
				{
					// {?foo}...{/foo} is only kept if foo is set and not empty,
					// {!foo}...{/foo} only if it is not.
					const auto want = varname[0] == '?';
					const auto name = varname.substr(1);
					const auto endtag = "{/" + name + "}";
					auto close = str.find(endtag, endidx + 1);
					if (close == Warden::string::npos)
						close = str.length();

					auto cond = vars.find(name);
					if ((cond != vars.end() && !cond->second.empty()) == want)
						out.append(Warden::Template(str.substr(endidx + 1, close - endidx - 1), vars));

					idx = close == str.length() ? close : close + endtag.length() - 1;
					break;
				}

				auto var = vars.find(varname);
				if (var != vars.end())
				{
					// We have a variable, replace it in the string.
					out.append(var->second);
				}

				idx = endidx;
				break;
			}
		}
	}
	return out;
}
