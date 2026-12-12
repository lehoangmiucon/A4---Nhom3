final _repeatedTitleCampus = RegExp(
  r'^Cơ sở\s+(?=Cơ sở(?:\s|$))',
  caseSensitive: false,
  unicode: true,
);
final _repeatedBodyCampus = RegExp(
  r'^((?:Báo cáo mới|Báo cáo ưu tiên cao) tại)\s+cơ sở\s+(?=cơ sở(?:\s|$))',
  caseSensitive: false,
  unicode: true,
);

String ticketNoticeTitle(String value) =>
    value.replaceFirst(_repeatedTitleCampus, '');

String ticketNoticeBody(String value) =>
    value.replaceFirstMapped(_repeatedBodyCampus, (match) => '${match[1]} ');
