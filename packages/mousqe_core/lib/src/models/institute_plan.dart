import 'package:freezed_annotation/freezed_annotation.dart';

part 'institute_plan.freezed.dart';
part 'institute_plan.g.dart';

/// ✅ م.11.7 — «حساب المعهد في نزلاً» (`GET /admin/institutes/{uuid}/plan`): ما يقرّره الفريقُ وحده في معهد —
/// حالتُه، وحدودُه مع ما استُعمل منها، وميزاتُه، وآخرُ القرارات. نظيرُ البطاقة نفسِها في صفحة المعهد باللوحة.
@freezed
abstract class InstitutePlan with _$InstitutePlan {
  const InstitutePlan._();

  const factory InstitutePlan({
    required String uuid,
    required String name,
    @Default('active') String status,
    @Default('يعمل') String statusLabel,
    String? suspendedReason,
    String? source,
    String? signedUpAt,
    @Default(<PlanLimit>[]) List<PlanLimit> limits,
    @Default(<PlanFeature>[]) List<PlanFeature> features,
    @Default(<PlanEvent>[]) List<PlanEvent> events,
  }) = _InstitutePlan;

  factory InstitutePlan.fromJson(Map<String, dynamic> json) => _$InstitutePlanFromJson(json);

  bool get isOperational => status == 'active';

  bool get signedUpByItself => source == 'self_signup';
}

/// حدٌّ واحد: `limit` بلا قيمة يعني «بلا حد».
@freezed
abstract class PlanLimit with _$PlanLimit {
  const factory PlanLimit({
    required String key,
    required String label,
    int? limit,
    @Default(0) int usage,
  }) = _PlanLimit;

  factory PlanLimit.fromJson(Map<String, dynamic> json) => _$PlanLimitFromJson(json);
}

@freezed
abstract class PlanFeature with _$PlanFeature {
  const factory PlanFeature({
    required String key,
    required String label,
    @Default(true) bool enabled,
  }) = _PlanFeature;

  factory PlanFeature.fromJson(Map<String, dynamic> json) => _$PlanFeatureFromJson(json);
}

/// قرارٌ مسجَّل (`institute_events`): الحالة، أو الحدود، أو الميزات.
@freezed
abstract class PlanEvent with _$PlanEvent {
  const PlanEvent._();

  const factory PlanEvent({
    required String event,
    // ✅ م.11.8 — سطرُ الحدث من الخادم (InstituteEvent::label)؛ ما بعده احتياطٌ لخادمٍ أقدم.
    String? label,
    Map<String, dynamic>? data,
    String? actor,
    String? createdAt,
  }) = _PlanEvent;

  factory PlanEvent.fromJson(Map<String, dynamic> json) => _$PlanEventFromJson(json);

  String get description => label ?? switch (event) {
        'status_changed' => switch (data?['to']) {
            'active' => 'فُعّل المعهد',
            'suspended' => 'أُوقف المعهد${(data?['reason'] as String?)?.isNotEmpty == true ? ': ${data!['reason']}' : ''}',
            'archived' => 'أُرشف المعهد',
            _ => 'تغيّرت الحالة',
          },
        'limits_changed' => 'عُدّلت الحدود',
        'features_changed' => 'عُدّلت الميزات',
        _ => event,
      };
}
