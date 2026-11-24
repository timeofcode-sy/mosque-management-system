import 'package:freezed_annotation/freezed_annotation.dart';

part 'onboarding_step.freezed.dart';
part 'onboarding_step.g.dart';

/// ✅ م.11.8a — خطوةٌ من «ابدأ هنا» (`GET /admin/institute/onboarding`): ما بقي على المعهد الجديد حتى أوّل تفقّد،
/// محسوباً على الخادم من بيانات المعهد نفسِها.
@freezed
abstract class OnboardingStep with _$OnboardingStep {
  const factory OnboardingStep({
    required String key,
    required String title,
    @Default('') String hint,
    @Default(false) bool done,
  }) = _OnboardingStep;

  factory OnboardingStep.fromJson(Map<String, dynamic> json) => _$OnboardingStepFromJson(json);
}
